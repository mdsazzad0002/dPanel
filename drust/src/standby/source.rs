//! The main server's side: what one standby may reach here, and how the site
//! stops taking writes once its standby has taken over.
//!
//! A standby signs in over SSH as `dpanel-standby`, an account with no shell
//! whose keys may do one thing: forward to MariaDB and to dPanel's rsync on
//! loopback. The rsync daemon reads each site's home as that site's user, and
//! only ever reads.

use std::{
    fs,
    path::PathBuf,
};

use serde::{Deserialize, Serialize};
use serde_json::{Value, json};

use super::{Database, Store, check_databases, check_id, check_owner, config, now, short, sql::{Server, quote}, write_private};
use crate::{app, platform::{self, account::{AccountGroup, AccountSpec, NO_LOGIN_SHELL}, fs::FileMode}};

const ACCOUNT: &str = "dpanel-standby";
/// The account's home (`platform::Paths::service_home`): readable by sshd as
/// the account; holds public keys only.
fn account_home() -> PathBuf {
    platform::paths().service_home(ACCOUNT)
}

#[derive(Clone, Debug, Serialize, Deserialize)]
pub(crate) struct Source {
    pub id: String,
    pub site_owner: String,
    pub databases: Vec<Database>,
    /// Empty once the standby's access has been taken away.
    pub public_key: String,
    pub rsync_password: String,
    /// The write grants taken away when the standby took over.
    #[serde(default)]
    pub fenced: Vec<Grant>,
    #[serde(default)]
    pub fenced_at: Option<String>,
}

/// One `mysql.db` row: who may use which database from where.
#[derive(Clone, Debug, PartialEq, Serialize, Deserialize)]
pub(crate) struct Grant {
    pub user: String,
    pub host: String,
    pub database: String,
}

fn replication_user(id: &str) -> String {
    format!("dpsb_{}", short(id))
}

/// Whether a standby could follow this server now, and what is in the way.
pub(crate) fn check(server: &Server) -> Value {
    let mut blockers = Vec::new();
    let mut binlog = false;
    match config::require_mariadb(server) {
        Ok(()) => binlog = config::binlog_on(server).unwrap_or(false),
        Err(error) => blockers.push(error),
    }
    if let Err(error) = super::tool("rsync") {
        blockers.push(error);
    }
    blockers.extend(ssh_blockers(crate::ssh_login::sshd_effective_config().as_deref()));
    json!({ "binlog": binlog, "blockers": blockers, "ssh_port": crate::ssh_login::SshdPolicy::read().port.unwrap_or(22) })
}

/// sshd settings that would turn the standby away.
fn ssh_blockers(config: Option<&str>) -> Vec<String> {
    let Some(config) = config else {
        return vec!["The SSH server (sshd) is not installed or its settings cannot be read.".into()];
    };
    let values = |key: &str| -> Vec<&str> {
        config.lines().filter_map(|line| line.split_once(' ')).filter(|(name, _)| *name == key).flat_map(|(_, value)| value.split_whitespace()).collect()
    };
    let mut blockers = Vec::new();
    if values("pubkeyauthentication").first() == Some(&"no") {
        blockers.push("sshd has public key logins turned off (PubkeyAuthentication no).".into());
    }
    if matches!(values("allowtcpforwarding").first(), Some(&"no") | Some(&"remote")) || values("disableforwarding").first() == Some(&"yes") {
        blockers.push("sshd has port forwarding turned off (AllowTcpForwarding). Allow it at least for dpanel-standby.".into());
    }
    let users = values("allowusers");
    if !users.is_empty() && !users.iter().any(|user| *user == "*" || user.split('@').next() == Some(ACCOUNT)) {
        blockers.push("sshd only lets some accounts in (AllowUsers). Add dpanel-standby to them.".into());
    }
    blockers
}

/// Lets one standby in. Calling it again replaces the key and passwords.
pub(crate) fn grant(store: &Store, server: &Server, id: &str, site_owner: &str, public_key: &str, databases: &[Database]) -> Result<Value, String> {
    check_id(id)?;
    check_owner(site_owner)?;
    check_databases(databases)?;
    let public_key = check_public_key(public_key)?;
    config::require_mariadb(server)?;
    super::tool("rsync")?;
    if !platform::paths().site_home(site_owner).is_dir() {
        return Err(format!("{site_owner} has no home folder on this server."));
    }
    if !databases.is_empty() {
        if !config::binlog_on(server)? {
            return Err("MariaDB's binlog is off on the main server.".into());
        }
        // Statement format would lose writes the filter cannot place.
        server.run("SET GLOBAL binlog_format=ROW;")?;
    }
    let server_id = config::ensure_server_id(store, server, None)?;
    let mut settings = config::settings(store);
    if settings.rsync_port == 0 {
        settings.rsync_port = free_port()?;
        config::save(store, &settings)?;
    }
    config::write(store, server)?;

    let password = app::random_hex(24).map_err(|error| error.to_string())?;
    server.run(&grant_sql(&replication_user(id), &password, databases))?;

    let source = Source {
        id: id.into(),
        site_owner: site_owner.into(),
        databases: databases.to_vec(),
        public_key,
        rsync_password: app::random_hex(24).map_err(|error| error.to_string())?,
        fenced: Vec::new(),
        fenced_at: None,
    };
    store.write("sources", id, &source)?;
    publish(store)?;

    Ok(json!({
        "ssh_user": ACCOUNT,
        "ssh_port": crate::ssh_login::SshdPolicy::read().port.unwrap_or(22),
        "host_keys": host_keys(),
        "server_id": server_id,
        "mysql_port": server.value("SELECT @@global.port;")?.parse::<u16>().unwrap_or(3306),
        "mysql_user": replication_user(id),
        "mysql_password": password,
        "rsync_port": settings.rsync_port,
        "rsync_password": source.rsync_password,
    }))
}

/// Takes the standby's access away. A fence stays until [`unfence`].
pub(crate) fn revoke(store: &Store, server: &Server, id: &str) -> Result<(), String> {
    check_id(id)?;
    let Some(source) = store.read::<Source>("sources", id) else {
        return Ok(());
    };
    server.run(&drop_user_sql(&replication_user(id)))?;
    let _ = fs::remove_file(secrets_path(store, id));
    if source.fenced.is_empty() {
        store.remove("sources", id);
    } else {
        store.update::<Source>("sources", id, |source| source.public_key.clear())?;
    }
    publish(store)
}

/// Makes the site's databases read-only here, so nothing is written to the
/// old copy while visitors still reach it. Remembers who could write.
pub(crate) fn fence(store: &Store, server: &Server, id: &str) -> Result<(), String> {
    check_id(id)?;
    let source: Source = store.read("sources", id).ok_or("This standby copy does not exist on this server.")?;
    let mut grants = source.fenced.clone();
    for grant in writers(server, &source.databases)? {
        if !grants.contains(&grant) {
            grants.push(grant);
        }
    }
    // Stored first: a crash half way must not forget who could write.
    store.update::<Source>("sources", id, |source| {
        source.fenced = grants.clone();
        source.fenced_at.get_or_insert_with(now);
    })?;
    for grant in &grants {
        read_only(server, grant)?;
    }
    disconnect(server, &grants);
    Ok(())
}

/// Gives the rights [`fence`] took back, to use this server's copy again.
pub(crate) fn unfence(store: &Store, server: &Server, id: &str) -> Result<(), String> {
    check_id(id)?;
    let source: Source = store.read("sources", id).ok_or("This standby copy does not exist on this server.")?;
    for grant in &source.fenced {
        writable(server, grant)?;
    }
    disconnect(server, &source.fenced);
    if source.public_key.is_empty() {
        store.remove("sources", id);
    } else {
        store.update::<Source>("sources", id, |source| {
            source.fenced.clear();
            source.fenced_at = None;
        })?;
    }
    Ok(())
}

/// Everyone but replication who holds rights on these databases. `mysql.db`
/// keeps a name as it was granted, with or without its `_` escaped.
pub(super) fn writers(server: &Server, databases: &[Database]) -> Result<Vec<Grant>, String> {
    if databases.is_empty() {
        return Ok(Vec::new());
    }
    let names = databases
        .iter()
        .flat_map(|database| [quote(&database.name), quote(&database.name.replace('_', "\\_"))])
        .collect::<Vec<_>>()
        .join(",");
    let rows = server.rows(&format!("SELECT User, Host, Db FROM mysql.db WHERE User <> '' AND User NOT LIKE 'dpsb\\_%' AND Db IN ({names});"))?;
    Ok(rows
        .into_iter()
        .filter_map(|row| match row.as_slice() {
            [user, host, database] => Some(Grant { user: user.clone(), host: host.clone(), database: database.clone() }),
            _ => None,
        })
        .collect())
}

fn account(grant: &Grant) -> String {
    format!("{}@{}", quote(&grant.user), quote(&grant.host))
}

fn database(grant: &Grant) -> String {
    format!("`{}`.*", grant.database.replace('`', "``"))
}

/// Not logged to the binlog: the standby of this server decides for itself.
pub(super) fn read_only(server: &Server, grant: &Grant) -> Result<(), String> {
    let (on, to) = (database(grant), account(grant));
    // GRANT first: REVOKE fails when there is nothing to take.
    server.run(&format!("SET sql_log_bin=0; GRANT SELECT ON {on} TO {to}; REVOKE ALL PRIVILEGES ON {on} FROM {to}; GRANT SELECT, SHOW VIEW ON {on} TO {to};"))
}

pub(super) fn writable(server: &Server, grant: &Grant) -> Result<(), String> {
    server.run(&format!("SET sql_log_bin=0; GRANT ALL PRIVILEGES ON {} TO {};", database(grant), account(grant)))
}

/// Open connections keep the rights they started with; new ones do not.
pub(super) fn disconnect(server: &Server, grants: &[Grant]) {
    let mut users: Vec<&str> = grants.iter().map(|grant| grant.user.as_str()).collect();
    users.sort_unstable();
    users.dedup();
    for user in users {
        let _ = server.run(&format!("KILL USER {};", quote(user)));
    }
}

fn grant_sql(user: &str, password: &str, databases: &[Database]) -> String {
    let mut sql = String::from("SET sql_log_bin=0;\n");
    for host in ["127.0.0.1", "localhost"] {
        let account = format!("{}@{}", quote(user), quote(host));
        sql.push_str(&format!("DROP USER IF EXISTS {account};\nCREATE USER {account} IDENTIFIED BY {};\n", quote(password)));
        if databases.is_empty() {
            continue;
        }
        sql.push_str(&format!("GRANT REPLICATION SLAVE, REPLICATION CLIENT ON *.* TO {account};\nGRANT SELECT ON mysql.proc TO {account};\n"));
        for database in databases {
            // Escaped, so `shop_db` does not also open `shopXdb`.
            let name = database.name.replace('_', "\\_");
            sql.push_str(&format!("GRANT SELECT, SHOW VIEW, TRIGGER, EVENT, LOCK TABLES ON `{name}`.* TO {account};\n"));
        }
    }
    sql
}

fn drop_user_sql(user: &str) -> String {
    let user = quote(user);
    format!("SET sql_log_bin=0; DROP USER IF EXISTS {user}@'127.0.0.1'; DROP USER IF EXISTS {user}@'localhost';")
}

/// Only the two parts of a key that name it: no options, no second line.
fn check_public_key(key: &str) -> Result<String, String> {
    let mut parts = key.split_whitespace();
    let (kind, body) = (parts.next().unwrap_or_default(), parts.next().unwrap_or_default());
    let valid = kind == "ssh-ed25519" && (60..=100).contains(&body.len()) && body.bytes().all(|byte| byte.is_ascii_alphanumeric() || b"+/=".contains(&byte));
    if valid { Ok(format!("{kind} {body}")) } else { Err("The standby's SSH key is not valid.".into()) }
}

fn free_port() -> Result<u16, String> {
    std::net::TcpListener::bind(("127.0.0.1", 0))
        .and_then(|listener| listener.local_addr())
        .map(|address| address.port())
        .map_err(|error| format!("No free local port: {error}"))
}

fn host_keys() -> Vec<String> {
    ["ed25519", "ecdsa", "rsa"]
        .iter()
        .filter_map(|kind| fs::read_to_string(platform::paths().ssh_dir().join(format!("ssh_host_{kind}_key.pub"))).ok())
        .filter_map(|line| {
            let mut parts = line.split_whitespace();
            Some(format!("{} {}", parts.next()?, parts.next()?))
        })
        .collect()
}

/// Writes the account's keys and rsync's modules for the standbys stored now.
fn publish(store: &Store) -> Result<(), String> {
    let sources: Vec<Source> = store.list::<Source>("sources").into_iter().filter(|source| !source.public_key.is_empty()).collect();
    let accounts = platform::accounts();
    let exists = accounts.exists(ACCOUNT).map_err(|error| error.to_string())?;
    let home_dir = account_home();
    let home = home_dir.as_path();
    if !exists {
        if sources.is_empty() {
            return Ok(());
        }
        accounts
            .create(&AccountSpec { name: ACCOUNT, shell: NO_LOGIN_SHELL, home: Some(home), create_home: true, uid: None, share_uid: false, group: AccountGroup::Own })
            .map_err(|error| format!("The account {ACCOUNT} could not be made: {error}"))?;
    }
    let mysql_port = Server::local().value("SELECT @@global.port;").ok().and_then(|port| port.parse().ok()).unwrap_or(3306);
    let rsync_port = config::settings(store).rsync_port;
    // Root owns the keys, so nothing that gets in as the account can add one.
    let ssh = home.join(".ssh");
    let keys = ssh.join("authorized_keys");
    let files = platform::files();
    let written = (|| -> std::io::Result<()> {
        fs::create_dir_all(&ssh)?;
        fs::write(ssh.join("keys.tmp"), authorized_keys(&sources, mysql_port, rsync_port))?;
        fs::rename(ssh.join("keys.tmp"), &keys)
    })();
    written.map_err(|error| format!("Unable to write {}: {error}", keys.display()))?;
    for (path, mode) in [(home, FileMode::Executable), (ssh.as_path(), FileMode::Executable), (keys.as_path(), FileMode::Shared)] {
        let root = platform::fs::OwnerId { uid: 0, gid: 0 };
        files.set_owner(path, &root).and_then(|_| files.set_mode(path, mode)).map_err(|error| error.to_string())?;
    }

    for source in &sources {
        write_private(&secrets_path(store, &source.id), format!("standby:{}\n", source.rsync_password).as_bytes())?;
    }
    let modules: Vec<(Source, u32, u32, PathBuf)> = sources
        .into_iter()
        .filter_map(|source| {
            let owner = accounts.lookup(&source.site_owner).ok().filter(|owner| owner.uid != 0)?;
            let home = platform::paths().site_home(&source.site_owner);
            Some((source, owner.uid, owner.gid, home))
        })
        .collect();
    write_private(&rsync_config_path(store), rsync_config(store, rsync_port, &modules).as_bytes())
}

pub(super) fn rsync_config_path(store: &Store) -> PathBuf {
    store.root().join("rsyncd.conf")
}

fn secrets_path(store: &Store, id: &str) -> PathBuf {
    store.root().join(format!("rsync-{id}.secret"))
}

fn authorized_keys(sources: &[Source], mysql_port: u16, rsync_port: u16) -> String {
    let mut text = String::from("# Managed by dPanel: standby copies of websites. Changes are overwritten.\n");
    for source in sources {
        text.push_str(&format!(
            "restrict,port-forwarding,command=\"{NO_LOGIN_SHELL}\",permitopen=\"127.0.0.1:{mysql_port}\",permitopen=\"127.0.0.1:{rsync_port}\" {} standby-{}\n",
            source.public_key, source.id
        ));
    }
    text
}

/// `.ssh` holds keys to this server and `.trash` what was thrown away;
/// neither belongs on the standby.
fn rsync_config(store: &Store, port: u16, modules: &[(Source, u32, u32, PathBuf)]) -> String {
    let mut text = format!(
        "# Managed by dPanel.\naddress = 127.0.0.1\nport = {port}\nuse chroot = yes\nread only = yes\nlist = no\nreverse lookup = no\nmax connections = 64\ntimeout = 300\nlog file = /dev/null\nlock file = {}\n",
        store.root().join("rsyncd.lock").display()
    );
    for (source, uid, gid, home) in modules {
        text.push_str(&format!(
            "\n[{}]\npath = {}\nuid = {uid}\ngid = {gid}\nauth users = standby\nsecrets file = {}\nexclude = /.ssh/ /.trash/\n",
            source.id,
            home.display(),
            secrets_path(store, &source.id).display()
        ));
    }
    text
}

#[cfg(test)]
pub(super) fn tests_grant_sql(user: &str, password: &str, databases: &[Database]) -> String {
    grant_sql(user, password, databases)
}

#[cfg(test)]
pub(super) fn tests_source(id: &str, databases: &[Database]) -> Source {
    Source { id: id.into(), site_owner: "shop".into(), databases: databases.to_vec(), public_key: "ssh-ed25519 AAAA".into(), rsync_password: "p".into(), fenced: vec![], fenced_at: None }
}

#[cfg(test)]
mod tests {
    use super::*;

    const ID: &str = "0b9f6a52-5d3c-4c55-9a57-1f6f2c1f0a11";

    fn source() -> Source {
        tests_source(ID, &[])
    }

    #[test]
    fn a_key_may_only_forward_to_the_two_local_ports() {
        let text = authorized_keys(&[source()], 3306, 40001);
        let line = text.lines().nth(1).unwrap();
        assert!(line.starts_with("restrict,port-forwarding,command=\"/usr/sbin/nologin\","), "{line}");
        assert!(line.contains("permitopen=\"127.0.0.1:3306\",permitopen=\"127.0.0.1:40001\" ssh-ed25519 AAAA "), "{line}");
    }

    #[test]
    fn a_key_with_options_or_a_second_line_is_refused() {
        let body = "AAAAC3NzaC1lZDI1NTE5AAAAIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA";
        assert_eq!(check_public_key(&format!("ssh-ed25519 {body} me@x\n")).unwrap(), format!("ssh-ed25519 {body}"));
        assert!(check_public_key(&format!("command=\"x\" ssh-ed25519 {body}")).is_err());
        assert!(check_public_key("ssh-rsa AAAA").is_err());
        assert!(check_public_key("").is_err());
    }

    #[test]
    fn rsync_reads_one_home_as_its_owner() {
        let folder = tempfile::tempdir().unwrap();
        let text = rsync_config(&Store::at(folder.path()), 40001, &[(source(), 1005, 1006, "/home/shop".into())]);
        for line in ["address = 127.0.0.1", "read only = yes", "path = /home/shop", "uid = 1005", "gid = 1006", "auth users = standby"] {
            assert!(text.lines().any(|found| found == line), "{line} in {text}");
        }
    }

    #[test]
    fn ssh_settings_that_turn_the_standby_away_are_named() {
        assert!(ssh_blockers(Some("port 22\npubkeyauthentication yes\nallowtcpforwarding yes")).is_empty());
        assert_eq!(ssh_blockers(Some("allowtcpforwarding no")).len(), 1);
        assert_eq!(ssh_blockers(Some("allowusers root deploy")).len(), 1);
        assert!(ssh_blockers(Some("allowusers root dpanel-standby")).is_empty());
        assert_eq!(ssh_blockers(None).len(), 1);
    }

    #[test]
    fn the_replication_account_reads_only_the_sites_databases() {
        let database = Database { name: "shop_db".into(), user: String::new(), password: String::new() };
        let sql = grant_sql("dpsb_1", "pw", &[database]);
        assert!(sql.contains("GRANT SELECT, SHOW VIEW, TRIGGER, EVENT, LOCK TABLES ON `shop\\_db`.* TO 'dpsb_1'@'127.0.0.1'"));
        assert!(!sql.contains("ALL PRIVILEGES"));
        // No databases: the account can sign in and see nothing.
        assert!(!grant_sql("dpsb_1", "pw", &[]).contains("GRANT"));
    }
}
