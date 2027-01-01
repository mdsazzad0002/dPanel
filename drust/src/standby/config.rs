//! `90-dpanel-standby.cnf`: the settings replication needs to survive a
//! restart of MariaDB. A main server needs its binlog; a standby needs each
//! copy's filter, without which it would replay every database of the main
//! server. One server may be both, so one file is written from all of it.

use std::{fs, path::PathBuf};

use serde::{Deserialize, Serialize};

use super::{Store, copy::Copy, sql::Server};
use crate::platform;

const FILE: &str = "90-dpanel-standby.cnf";

#[derive(Clone, Debug, Default, Serialize, Deserialize)]
pub(crate) struct Settings {
    #[serde(default)]
    pub server_id: u32,
    /// Set when dPanel turned the binlog on; an admin's own stays theirs.
    #[serde(default)]
    pub binlog: bool,
    /// Where the main server's rsync listens, on loopback.
    #[serde(default)]
    pub rsync_port: u16,
}

pub(crate) fn settings(store: &Store) -> Settings {
    store.read("server", "settings").unwrap_or_default()
}

pub(crate) fn save(store: &Store, settings: &Settings) -> Result<(), String> {
    store.write("server", "settings", settings)
}

fn path() -> Result<PathBuf, String> {
    platform::paths()
        .mariadb_config_dirs()
        .into_iter()
        .find(|folder| folder.is_dir())
        .map(|folder| folder.join(FILE))
        .ok_or_else(|| "MariaDB's settings folder was not found on this server.".into())
}

/// `shop_db.%` with the `_` taken literally, as replication filters need it.
pub(crate) fn wild_pattern(database: &str) -> String {
    format!("{}.%", database.replace('_', "\\_"))
}

pub(crate) fn render(settings: &Settings, copies: &[(String, Vec<String>)], own_start: bool) -> String {
    let mut text = String::from("# Managed by dPanel (standby copies of websites). Changes are overwritten.\n[mysqld]\n");
    if settings.server_id > 0 {
        text.push_str(&format!("server_id = {}\n", settings.server_id));
    }
    if settings.binlog {
        text.push_str("log_bin = dpanel-bin\nbinlog_format = ROW\nexpire_logs_days = 7\nmax_binlog_size = 256M\n");
    }
    if own_start && !copies.is_empty() {
        // drust starts each copy once it has seen its filter in place.
        text.push_str("skip_slave_start\n");
    }
    for (connection, databases) in copies {
        for database in databases {
            text.push_str(&format!("{connection}.replicate_wild_do_table = \"{}\"\n", wild_pattern(database).replace('\\', "\\\\")));
        }
    }
    text
}

/// Writes the file for what is stored now.
pub(crate) fn write(store: &Store, server: &Server) -> Result<(), String> {
    let copies: Vec<(String, Vec<String>)> = store
        .list::<Copy>("copies")
        .into_iter()
        .filter(|copy| copy.replicates())
        .map(|copy| (copy.connection(), copy.databases.iter().map(|database| database.name.clone()).collect()))
        .collect();
    // Replication an admin set up by hand still starts with MariaDB.
    let foreign = server
        .rows("SHOW ALL SLAVES STATUS;")
        .unwrap_or_default()
        .iter()
        .any(|row| row.first().is_some_and(|name| !name.starts_with("dp_")));
    let target = path()?;
    let temporary = target.with_extension("tmp");
    fs::write(&temporary, render(&settings(store), &copies, !foreign))
        .and_then(|_| fs::rename(&temporary, &target))
        .map_err(|error| format!("Unable to write {}: {error}", target.display()))
}

/// Gives this server an id of its own; every fresh MariaDB has 1. `taken` is
/// the other server's.
pub(crate) fn ensure_server_id(store: &Store, server: &Server, taken: Option<u32>) -> Result<u32, String> {
    let current: u32 = server.value("SELECT @@global.server_id;")?.parse().unwrap_or(0);
    let mut state = settings(store);
    if current > 1 && Some(current) != taken {
        if state.server_id != 0 && state.server_id != current {
            state.server_id = current;
            save(store, &state)?;
        }
        return Ok(current);
    }
    let mut bytes = [0u8; 4];
    platform::random_bytes(&mut bytes).map_err(|error| error.to_string())?;
    let mut chosen = (u32::from_le_bytes(bytes) >> 1).max(1000);
    if Some(chosen) == taken {
        chosen += 1;
    }
    server.run(&format!("SET GLOBAL server_id={chosen};"))?;
    state.server_id = chosen;
    save(store, &state)?;
    Ok(chosen)
}

/// Whether this server writes a binlog another one can follow.
pub(crate) fn binlog_on(server: &Server) -> Result<bool, String> {
    Ok(server.value("SELECT @@global.log_bin;")? == "1")
}

pub(crate) fn require_mariadb(server: &Server) -> Result<(), String> {
    let version = server.value("SELECT VERSION();").map_err(|error| format!("MariaDB does not answer: {error}"))?;
    if version.to_ascii_lowercase().contains("mariadb") {
        Ok(())
    } else {
        Err(format!("Standby copies need MariaDB; this server runs MySQL {version}."))
    }
}

/// Turns the binlog on. MariaDB only reads that at start, so it restarts:
/// every site's database is away for a few seconds.
pub(crate) fn enable_binlog(store: &Store, server: &Server) -> Result<(), String> {
    require_mariadb(server)?;
    ensure_server_id(store, server, None)?;
    if binlog_on(server)? {
        return Ok(());
    }
    let mut state = settings(store);
    state.binlog = true;
    save(store, &state)?;
    write(store, server)?;
    let restarted = platform::services().restart("mariadb").map_err(|error| error.to_string()).and_then(|_| {
        for _ in 0..30 {
            if let Ok(on) = binlog_on(server) {
                return if on { Ok(()) } else { Err("MariaDB restarted without its binlog.".into()) };
            }
            std::thread::sleep(std::time::Duration::from_secs(1));
        }
        Err("MariaDB did not answer after its restart.".to_string())
    });
    if let Err(error) = restarted {
        // Better no standby than no databases: take the setting back.
        state.binlog = false;
        let _ = save(store, &state);
        let _ = write(store, server);
        let _ = platform::services().restart("mariadb");
        return Err(format!("The binlog could not be turned on, and the change was undone: {error}"));
    }
    Ok(())
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn each_copy_is_filtered_to_its_own_databases() {
        let settings = Settings { server_id: 42, binlog: false, rsync_port: 0 };
        let text = render(&settings, &[("dp_x".into(), vec!["shop_db".into(), "blog".into()])], true);
        assert!(text.contains("server_id = 42\n"));
        assert!(text.contains("skip_slave_start\n"));
        assert!(text.contains("dp_x.replicate_wild_do_table = \"shop\\\\_db.%\"\n"), "{text}");
        assert!(text.contains("dp_x.replicate_wild_do_table = \"blog.%\"\n"));
        assert!(!text.contains("log_bin"));
    }

    #[test]
    fn an_admins_own_replication_still_starts_by_itself() {
        let text = render(&Settings::default(), &[("dp_x".into(), vec!["a".into()])], false);
        assert!(!text.contains("skip_slave_start"));
    }

    #[test]
    fn only_a_main_server_gets_a_binlog() {
        let text = render(&Settings { server_id: 7, binlog: true, rsync_port: 0 }, &[], true);
        assert!(text.contains("log_bin = dpanel-bin\n") && text.contains("binlog_format = ROW\n"));
        assert!(!text.contains("skip_slave_start"));
    }
}
