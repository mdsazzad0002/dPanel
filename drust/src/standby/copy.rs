//! One website's copy on the standby server.
//!
//! `seeding` → `running` → `promoting` → `promoted`. A first copy that fails
//! stays `seeding` with its error and is tried again; a takeover that would
//! lose data goes back to `running` and says so.

use std::{
    fs,
    io::Read,
    net::{SocketAddr, TcpListener, TcpStream},
    path::{Path, PathBuf},
    process::{Child, Command, Stdio},
    sync::{Arc, Mutex},
    time::{Duration, Instant},
};

use serde::{Deserialize, Serialize};
use serde_json::{Value, json};

use super::{Database, Store, check_databases, check_id, check_owner, config, lock, now, short, source, sql::{self, Server, quote}, write_private};
use crate::platform::{self, paths::Tool};

/// How long the last writes of a main server that still answers may take.
const CATCH_UP: u32 = 120;
/// How long received but not yet applied writes may take after it is gone.
const APPLY_REST: u32 = 600;

#[derive(Clone, Copy, Debug, PartialEq, Eq, Serialize, Deserialize)]
#[serde(rename_all = "snake_case")]
pub(crate) enum Phase {
    Seeding,
    Running,
    Promoting,
    Promoted,
}

/// What the main server answered when it let this standby in.
#[derive(Clone, Debug, Serialize, Deserialize)]
pub(crate) struct Access {
    pub ssh_host: String,
    pub ssh_port: u16,
    pub ssh_user: String,
    pub host_keys: Vec<String>,
    pub server_id: u32,
    pub mysql_port: u16,
    pub mysql_user: String,
    pub mysql_password: String,
    pub rsync_port: u16,
    pub rsync_password: String,
}

#[derive(Clone, Debug, Serialize, Deserialize)]
pub(crate) struct Copy {
    pub id: String,
    pub site_owner: String,
    pub databases: Vec<Database>,
    pub access: Access,
    /// Seconds between two file copies.
    pub files_every: u64,
    pub phase: Phase,
    /// The tunnel's ends here. Kept, because replication remembers its port.
    pub local_mysql: u16,
    pub local_rsync: u16,
    /// A whole copy of the site has been here since the last (re)start.
    #[serde(default)]
    pub complete: bool,
    #[serde(default)]
    pub files_at: Option<String>,
    #[serde(default)]
    pub files_warning: Option<String>,
    #[serde(default)]
    pub error: Option<String>,
    #[serde(default)]
    pub promoted_at: Option<String>,
    #[serde(default)]
    pub force: bool,
}

impl Copy {
    pub(crate) fn connection(&self) -> String {
        format!("dp_{}", short(&self.id))
    }

    pub(crate) fn replicates(&self) -> bool {
        self.phase != Phase::Promoted && !self.databases.is_empty()
    }

    fn main_server(&self) -> Server {
        Server::tunnel(self.local_mysql, &self.access.mysql_user, &self.access.mysql_password)
    }
}

#[derive(Deserialize)]
pub(crate) struct Start {
    pub id: String,
    pub site_owner: String,
    #[serde(default)]
    pub databases: Vec<Database>,
    pub access: Access,
    pub files_every: u64,
    /// Databases the panel knows as this website's. Any other one already
    /// here under the same name belongs to something else.
    #[serde(default)]
    pub replace: Vec<String>,
}

/// What lives only while drust runs.
#[derive(Default)]
pub(crate) struct Runtime {
    /// Held by whoever changes the site's data: first copy, files, takeover.
    pub work: Mutex<()>,
    pub tunnel: Mutex<Option<Child>>,
    /// When ssh may be tried again after it ended.
    pub tunnel_after: Mutex<Option<Instant>>,
    pub files_started: Mutex<Option<Instant>>,
    pub retry_after: Mutex<Option<Instant>>,
}

fn key_path(store: &Store, id: &str) -> PathBuf {
    store.root().join(format!("{id}.key"))
}

/// A new key for this copy; only its public half leaves the server.
pub(crate) fn make_key(store: &Store, id: &str) -> Result<String, String> {
    check_id(id)?;
    let folder = tempfile::Builder::new()
        .prefix("dpanel-standby-")
        .tempdir_in(platform::paths().temp_dir())
        .map_err(|error| format!("Unable to create a temporary key folder: {error}"))?;
    let key = folder.path().join("key");
    let output = Command::new(platform::paths().binary_or_name(Tool::SshKeygen))
        .args(["-q", "-t", "ed25519", "-N", "", "-C", "dpanel-standby", "-f"])
        .arg(&key)
        .output()
        .map_err(|error| format!("cannot run ssh-keygen: {error}"))?;
    if !output.status.success() {
        return Err(format!("ssh-keygen failed: {}", String::from_utf8_lossy(&output.stderr).trim()));
    }
    write_private(&key_path(store, id), &fs::read(&key).map_err(|error| error.to_string())?)?;
    fs::read_to_string(key.with_extension("pub")).map(|text| text.trim().to_string()).map_err(|error| error.to_string())
}

fn check_access(access: &Access) -> Result<(), String> {
    let word = |value: &str, extra: &[u8]| {
        !value.is_empty() && value.len() <= 255 && !value.starts_with('-') && value.bytes().all(|byte| byte.is_ascii_alphanumeric() || extra.contains(&byte))
    };
    if !word(&access.ssh_host, b".-:") || !word(&access.ssh_user, b"-_") {
        return Err("The main server's SSH address is not valid.".into());
    }
    if !word(&access.mysql_user, b"_") || !word(&access.mysql_password, b"") || !word(&access.rsync_password, b"") {
        return Err("The main server sent credentials that are not valid.".into());
    }
    let key = |line: &String| line.split(' ').count() == 2 && line.bytes().all(|byte| byte.is_ascii_graphic() || byte == b' ');
    if access.host_keys.is_empty() || !access.host_keys.iter().all(key) {
        return Err("The main server did not send its SSH host keys.".into());
    }
    Ok(())
}

/// Stores the copy; the worker makes the first copy from there. Starting an
/// existing one again makes it anew.
pub(crate) fn start(store: &Store, request: Start) -> Result<(), String> {
    check_id(&request.id)?;
    check_owner(&request.site_owner)?;
    check_databases(&request.databases)?;
    check_access(&request.access)?;
    super::tool("rsync")?;
    super::tool("ssh")?;
    if !platform::paths().site_home(&request.site_owner).is_dir() {
        return Err(format!("{} has no home folder on this server.", request.site_owner));
    }
    if !key_path(store, &request.id).is_file() {
        return Err("This copy has no SSH key yet.".into());
    }
    for other in store.list::<Copy>("copies") {
        if other.id == request.id || other.phase == Phase::Promoted {
            continue;
        }
        if other.site_owner == request.site_owner || other.databases.iter().any(|database| request.databases.iter().any(|wanted| wanted.name == database.name)) {
            return Err("Another standby copy on this server already uses that website's account or database.".into());
        }
    }
    if !request.databases.is_empty() {
        let server = Server::local();
        config::require_mariadb(&server)?;
        for database in request.databases.iter().filter(|database| !request.replace.contains(&database.name)) {
            if server.value(&format!("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME={};", quote(&database.name)))? != "0" {
                return Err(format!("This server already has a database named {} that is not this website's. Nothing was changed.", database.name));
            }
        }
    }
    // This server gave the site up earlier and now follows it: that fence
    // must not be lifted under the copy any more.
    for old in store.list::<source::Source>("sources") {
        if old.site_owner == request.site_owner && old.public_key.is_empty() {
            store.remove("sources", &old.id);
        }
    }
    let before: Option<Copy> = store.read("copies", &request.id);
    let (local_mysql, local_rsync) = match &before {
        Some(copy) => (copy.local_mysql, copy.local_rsync),
        None => free_ports()?,
    };
    store.write("copies", &request.id, &Copy {
        id: request.id.clone(),
        site_owner: request.site_owner,
        databases: request.databases,
        access: request.access,
        files_every: request.files_every.clamp(15, 86_400),
        phase: Phase::Seeding,
        local_mysql,
        local_rsync,
        complete: false,
        files_at: None,
        files_warning: None,
        error: None,
        promoted_at: None,
        force: false,
    })
}

/// Two ports free now and not another copy's, held together so they differ.
fn free_ports() -> Result<(u16, u16), String> {
    let bind = || TcpListener::bind(("127.0.0.1", 0)).map_err(|error| format!("No free local port: {error}"));
    let (one, two) = (bind()?, bind()?);
    let port = |listener: &TcpListener| listener.local_addr().map(|address| address.port()).map_err(|error| error.to_string());
    Ok((port(&one)?, port(&two)?))
}

fn tunnel_args(store: &Store, copy: &Copy) -> Vec<String> {
    let access = &copy.access;
    let mut args: Vec<String> = ["-N", "-T", "-F", platform::paths().null_device()].map(String::from).to_vec();
    for option in [
        "BatchMode=yes".to_string(),
        "IdentitiesOnly=yes".into(),
        "ExitOnForwardFailure=yes".into(),
        "ConnectTimeout=15".into(),
        "ServerAliveInterval=10".into(),
        "ServerAliveCountMax=3".into(),
        // Only the host key the main server's panel gave over HTTPS.
        "StrictHostKeyChecking=yes".into(),
        "GlobalKnownHostsFile=/dev/null".into(),
        format!("UserKnownHostsFile={}", store.root().join(format!("{}.hosts", copy.id)).display()),
        format!("HostKeyAlias=standby-{}", copy.id),
    ] {
        args.extend(["-o".into(), option]);
    }
    args.extend(["-i".into(), key_path(store, &copy.id).display().to_string(), "-p".into(), access.ssh_port.to_string()]);
    for (local, remote) in [(copy.local_mysql, access.mysql_port), (copy.local_rsync, access.rsync_port)] {
        args.extend(["-L".into(), format!("127.0.0.1:{local}:127.0.0.1:{remote}")]);
    }
    args.extend(["-l".into(), access.ssh_user.clone(), "--".into(), access.ssh_host.clone()]);
    args
}

fn tunnel_log(store: &Store, id: &str) -> PathBuf {
    store.root().join(format!("{id}.ssh.log"))
}

/// Starts the tunnel when it is not running.
pub(crate) fn ensure_tunnel(store: &Store, copy: &Copy, runtime: &Runtime) -> Result<(), String> {
    let mut tunnel = lock(&runtime.tunnel);
    if let Some(child) = tunnel.as_mut() {
        if matches!(child.try_wait(), Ok(None)) {
            return Ok(());
        }
        *tunnel = None;
        let wait = retry_wait(&fs::read_to_string(tunnel_log(store, &copy.id)).unwrap_or_default());
        *lock(&runtime.tunnel_after) = Some(Instant::now() + wait);
    }
    if lock(&runtime.tunnel_after).is_some_and(|at| Instant::now() < at) {
        return Ok(());
    }
    let hosts: String = copy.access.host_keys.iter().map(|key| format!("standby-{} {key}\n", copy.id)).collect();
    write_private(&store.root().join(format!("{}.hosts", copy.id)), hosts.as_bytes())?;
    let log = fs::File::create(tunnel_log(store, &copy.id)).map_err(|error| error.to_string())?;
    let child = Command::new(super::tool("ssh")?)
        .args(tunnel_args(store, copy))
        .stdin(Stdio::null())
        .stdout(Stdio::null())
        .stderr(Stdio::from(log))
        .spawn()
        .map_err(|error| format!("cannot run ssh: {error}"))?;
    *tunnel = Some(child);
    Ok(())
}

/// A refused key stays refused, and knocking every few seconds would get this
/// server banned by the main one's fail2ban.
fn retry_wait(log: &str) -> Duration {
    Duration::from_secs(if log.contains("Permission denied") { 900 } else { 10 })
}

pub(crate) fn close_tunnel(runtime: &Runtime) {
    *lock(&runtime.tunnel_after) = None;
    if let Some(mut child) = lock(&runtime.tunnel).take() {
        let _ = child.kill();
        let _ = child.wait();
    }
}

/// Whether the main server answers at the far end. The tunnel's own port
/// opens as soon as ssh runs, so only a greeting from the other side counts.
pub(crate) fn main_answers(copy: &Copy) -> bool {
    greets(copy.local_rsync, b"@RSYNCD:")
}

fn greets(port: u16, greeting: &[u8]) -> bool {
    let limit = Duration::from_secs(6);
    let Ok(mut stream) = TcpStream::connect_timeout(&SocketAddr::from(([127, 0, 0, 1], port)), limit) else {
        return false;
    };
    let _ = stream.set_read_timeout(Some(limit));
    let mut bytes = vec![0; greeting.len()];
    stream.read_exact(&mut bytes).is_ok() && bytes == greeting
}

fn wait_for_main(store: &Store, copy: &Copy) -> Result<(), String> {
    let until = Instant::now() + Duration::from_secs(30);
    while Instant::now() < until {
        if main_answers(copy) {
            return Ok(());
        }
        std::thread::sleep(Duration::from_millis(500));
    }
    Err(tunnel_error(store, copy))
}

pub(crate) fn tunnel_error(store: &Store, copy: &Copy) -> String {
    let text = fs::read_to_string(tunnel_log(store, &copy.id)).unwrap_or_default();
    let reason = text.lines().map(str::trim).filter(|line| !line.is_empty() && !line.starts_with("Warning:")).next_back().unwrap_or("no answer").to_string();
    format!("The main server cannot be reached over SSH ({}:{}): {reason}", copy.access.ssh_host, copy.access.ssh_port)
}

/// The whole first copy: databases, then replication from that moment on,
/// then files. The caller holds `work`.
pub(crate) fn seed(store: &Store, server: &Server, copy: &Copy, runtime: &Runtime) -> Result<(), String> {
    ensure_tunnel(store, copy, runtime)?;
    wait_for_main(store, copy)?;
    if !copy.databases.is_empty() {
        seed_databases(store, server, copy)?;
    }
    let warning = copy_files(copy)?;
    store.update::<Copy>("copies", &copy.id, |copy| {
        // A takeover asked for meanwhile keeps its phase.
        if copy.phase == Phase::Seeding {
            copy.phase = Phase::Running;
        }
        copy.complete = true;
        copy.files_at = Some(now());
        copy.files_warning = warning;
        copy.error = None;
    })?;
    Ok(())
}

pub(crate) fn seed_databases(store: &Store, server: &Server, copy: &Copy) -> Result<(), String> {
    let main = copy.main_server();
    let main_id: u32 = main.value("SELECT @@global.server_id;")?.parse().unwrap_or(0);
    config::ensure_server_id(store, server, Some(main_id))?;
    let dump = store.root().join(format!("{}.sql", copy.id));
    let _ = fs::remove_file(&dump);
    let names: Vec<&str> = copy.databases.iter().map(|database| database.name.as_str()).collect();
    let result = main.dump(&names, &dump).and_then(|_| {
        // Nothing here is touched until the new copy has fully arrived.
        stop_replication(server, copy)?;
        config::write(store, server)?;
        load(server, copy, &dump)
    });
    let _ = fs::remove_file(&dump);
    result
}

/// Puts a dump in place of the databases here and follows the main server
/// from the moment it was taken.
pub(crate) fn load(server: &Server, copy: &Copy, dump: &Path) -> Result<(), String> {
    let (file, position) = sql::dump_position(dump)?;
    for database in &copy.databases {
        server.run(&format!("SET sql_log_bin=0; DROP DATABASE IF EXISTS `{}`;", database.name))?;
    }
    server.load(dump)?;
    hold_events(server, copy, true)?;
    for database in &copy.databases {
        site_account(server, database)?;
    }
    read_only(server, copy)?;
    let connection = quote(&copy.connection());
    // Set for the running server; the settings file has it for the next start.
    let filter: Vec<String> = copy.databases.iter().map(|database| config::wild_pattern(&database.name)).collect();
    server.run(&format!(
        "CHANGE MASTER {connection} TO MASTER_HOST='127.0.0.1', MASTER_PORT={}, MASTER_USER={}, MASTER_PASSWORD={}, MASTER_LOG_FILE={}, MASTER_LOG_POS={position}, MASTER_USE_GTID=no, MASTER_CONNECT_RETRY=10, MASTER_HEARTBEAT_PERIOD=10;\nSET GLOBAL {}.replicate_wild_do_table={};",
        copy.local_mysql,
        quote(&copy.access.mysql_user),
        quote(&copy.access.mysql_password),
        quote(&file),
        copy.connection(),
        quote(&filter.join(",")),
    ))?;
    start_replication(server, copy)
}

/// Never starts without the filter: that would replay every database of the
/// main server over this server's own.
pub(crate) fn start_replication(server: &Server, copy: &Copy) -> Result<(), String> {
    let status = replica_status(server, copy)?;
    let filter = status.get("Replicate_Wild_Do_Table").map(String::as_str).unwrap_or_default();
    if !filter_matches(filter, copy) {
        stop_threads(server, copy);
        return Err("Replication is not started: MariaDB has lost the filter for this website. Rebuild the copy.".into());
    }
    server.run(&format!("START SLAVE {};", quote(&copy.connection())))
}

pub(crate) fn filter_matches(filter: &str, copy: &Copy) -> bool {
    let mut found: Vec<&str> = filter.split(',').filter(|part| !part.is_empty()).collect();
    let mut wanted: Vec<String> = copy.databases.iter().map(|database| config::wild_pattern(&database.name)).collect();
    found.sort_unstable();
    wanted.sort_unstable();
    !wanted.is_empty() && found.iter().copied().eq(wanted.iter().map(String::as_str))
}

pub(crate) fn replica_status(server: &Server, copy: &Copy) -> Result<std::collections::BTreeMap<String, String>, String> {
    server.record(&format!("SHOW SLAVE {} STATUS", quote(&copy.connection())))
}

pub(crate) fn stop_threads(server: &Server, copy: &Copy) {
    let _ = server.run(&format!("STOP SLAVE {};", quote(&copy.connection())));
}

/// Ends and forgets this copy's replication; nothing to do when there is none.
fn stop_replication(server: &Server, copy: &Copy) -> Result<(), String> {
    let connection = copy.connection();
    let known = server.rows("SHOW ALL SLAVES STATUS;")?.iter().any(|row| row.first() == Some(&connection));
    if !known {
        return Ok(());
    }
    let name = quote(&connection);
    server.run(&format!("STOP SLAVE {name}; RESET SLAVE {name} ALL;"))
}

/// The login in the site's own config, with the password it has there.
fn site_account(server: &Server, database: &Database) -> Result<(), String> {
    if database.user.is_empty() || database.password.is_empty() {
        return Ok(());
    }
    for host in ["127.0.0.1", "localhost"] {
        let account = format!("{}@{}", quote(&database.user), quote(host));
        let password = quote(&database.password);
        server.run(&format!(
            "SET sql_log_bin=0; CREATE USER IF NOT EXISTS {account} IDENTIFIED BY {password}; ALTER USER {account} IDENTIFIED BY {password}; GRANT SELECT ON `{}`.* TO {account};",
            database.name
        ))?;
    }
    Ok(())
}

/// The panel saw new database passwords on the main server: the site's own
/// config, copied with its files, signs in with those here too.
pub(crate) fn accounts(store: &Store, server: &Server, id: &str, databases: &[Database]) -> Result<(), String> {
    check_id(id)?;
    check_databases(databases)?;
    let copy = store.update::<Copy>("copies", id, |copy| {
        for known in &mut copy.databases {
            if let Some(new) = databases.iter().find(|new| new.name == known.name) {
                *known = new.clone();
            }
        }
    })?;
    if copy.phase != Phase::Running {
        return Ok(());
    }
    copy.databases.iter().try_for_each(|database| site_account(server, database))
}

/// A write here would break replication, so nobody can make one until the
/// takeover.
fn read_only(server: &Server, copy: &Copy) -> Result<(), String> {
    let grants = source::writers(server, &copy.databases)?;
    for grant in &grants {
        source::read_only(server, grant)?;
    }
    source::disconnect(server, &grants);
    Ok(())
}

fn writable(server: &Server, copy: &Copy) -> Result<(), String> {
    let grants = source::writers(server, &copy.databases)?;
    for grant in &grants {
        source::writable(server, grant)?;
    }
    source::disconnect(server, &grants);
    Ok(())
}

/// Scheduled events run on the main server and arrive here by replication;
/// running them here as well would write twice. `hold` puts them to sleep,
/// the takeover wakes exactly those.
fn hold_events(server: &Server, copy: &Copy, hold: bool) -> Result<(), String> {
    let (status, action) = if hold { ("ENABLED", "DISABLE ON SLAVE") } else { ("SLAVESIDE_DISABLED", "ENABLE") };
    for database in &copy.databases {
        let events = server.rows(&format!(
            "SELECT EVENT_NAME FROM information_schema.EVENTS WHERE EVENT_SCHEMA={} AND STATUS='{status}';",
            quote(&database.name)
        ))?;
        for event in events.iter().filter_map(|row| row.first()) {
            server.run(&format!("SET sql_log_bin=0; ALTER EVENT `{}`.`{}` {action};", database.name, event.replace('`', "``")))?;
        }
    }
    Ok(())
}

fn rsync_args(copy: &Copy, home: &Path) -> Vec<String> {
    let mut args: Vec<String> = ["-rlptH", "--delete", "--timeout=60", "--contimeout=15"].map(String::from).to_vec();
    // Excluded here too, so --delete leaves this server's own alone.
    for exclude in ["/.ssh/", "/.trash/", "/restored-*/"] {
        args.push(format!("--exclude={exclude}"));
    }
    args.push(format!("rsync://standby@127.0.0.1:{}/{}/", copy.local_rsync, copy.id));
    args.push(format!("{}/", home.display()));
    args
}

/// Brings the home up to date, writing as the site's own user. The text says
/// what was left out, if anything.
pub(crate) fn copy_files(copy: &Copy) -> Result<Option<String>, String> {
    let home = platform::paths().site_home(&copy.site_owner);
    let output = platform::run_as(&copy.site_owner, super::tool("rsync")?)?
        .env("RSYNC_PASSWORD", &copy.access.rsync_password)
        .args(rsync_args(copy, &home))
        .stdin(Stdio::null())
        .output()
        .map_err(|error| format!("cannot run rsync: {error}"))?;
    let stderr = String::from_utf8_lossy(&output.stderr);
    let reason: String = stderr.lines().filter(|line| !line.trim().is_empty()).take(4).collect::<Vec<_>>().join("; ").chars().take(800).collect();
    match output.status.code() {
        Some(0) => Ok(None),
        // 24: files went away while being copied, as on any busy site.
        Some(24) => Ok(None),
        // 23: some files could not be read or written; the rest are here.
        Some(23) => Ok(Some(format!("Some files could not be copied: {reason}"))),
        _ => Err(format!("The files could not be copied: {reason}")),
    }
}

/// Asks for the takeover; [`promote`] does it on the worker's thread.
pub(crate) fn request_promotion(store: &Store, id: &str, force: bool) -> Result<(), String> {
    check_id(id)?;
    let copy: Copy = store.read("copies", id).ok_or("This standby copy does not exist on this server.")?;
    if matches!(copy.phase, Phase::Promoting | Phase::Promoted) {
        return Ok(());
    }
    if !copy.complete {
        return Err("The first copy has not finished, so there is nothing complete to switch to yet.".into());
    }
    store.update::<Copy>("copies", id, |copy| {
        copy.phase = Phase::Promoting;
        copy.force = force;
        copy.error = None;
    })?;
    Ok(())
}

/// The takeover. With the main server still there, the last writes and files
/// come over first and anything missing stops it (unless forced); without it,
/// everything already received is applied.
pub(crate) fn promote(store: &Store, server: &Server, copy: &Copy, runtime: &Runtime) -> Result<(), String> {
    let alive = main_answers(copy);
    if !alive {
        // Frees a file copy that waits for a server that is gone.
        close_tunnel(runtime);
    }
    let _work = lock(&runtime.work);
    let mut notes = Vec::new();
    if alive {
        match copy_files(copy) {
            Ok(note) => notes.extend(note),
            Err(error) if copy.force => notes.push(error),
            Err(error) => return Err(error),
        }
    }
    if !copy.databases.is_empty() {
        let caught_up = if alive { catch_up(server, copy) } else { apply_received(server, copy) };
        match caught_up {
            Ok(()) => {}
            Err(error) if alive && !copy.force => return Err(error),
            Err(error) => notes.push(error),
        }
    }
    finish(store, server, copy)?;
    close_tunnel(runtime);
    store.update::<Copy>("copies", &copy.id, |copy| {
        copy.phase = Phase::Promoted;
        copy.promoted_at = Some(now());
        copy.error = (!notes.is_empty()).then(|| notes.join(" "));
    })?;
    config::write(store, server).or_else(|error| {
        eprintln!("[WARN] standby: {error}");
        Ok(())
    })
}

/// Ends replication and lets the site write here.
pub(crate) fn finish(store: &Store, server: &Server, copy: &Copy) -> Result<(), String> {
    if !copy.databases.is_empty() {
        stop_replication(server, copy)?;
        writable(server, copy)?;
        hold_events(server, copy, false)?;
    }
    for path in [key_path(store, &copy.id), store.root().join(format!("{}.hosts", copy.id)), tunnel_log(store, &copy.id)] {
        let _ = fs::remove_file(path);
    }
    Ok(())
}

pub(crate) fn catch_up(server: &Server, copy: &Copy) -> Result<(), String> {
    let end = copy.main_server().rows("SHOW MASTER STATUS;")?;
    let (file, position) = match end.first().map(Vec::as_slice) {
        Some([file, position, ..]) => (file.clone(), position.clone()),
        _ => return Err("The main server does not say how far its binlog goes.".into()),
    };
    wait_until(server, copy, &file, &position, CATCH_UP)
}

pub(crate) fn apply_received(server: &Server, copy: &Copy) -> Result<(), String> {
    let _ = server.run(&format!("STOP SLAVE {} IO_THREAD;", quote(&copy.connection())));
    let status = replica_status(server, copy)?;
    let field = |name: &str| status.get(name).cloned().unwrap_or_default();
    let (file, position) = (field("Master_Log_File"), field("Read_Master_Log_Pos"));
    if file.is_empty() || (file == field("Relay_Master_Log_File") && position == field("Exec_Master_Log_Pos")) {
        return Ok(());
    }
    if field("Slave_SQL_Running") != "Yes" {
        let _ = server.run(&format!("START SLAVE {} SQL_THREAD;", quote(&copy.connection())));
    }
    wait_until(server, copy, &file, &position, APPLY_REST)
}

fn wait_until(server: &Server, copy: &Copy, file: &str, position: &str, seconds: u32) -> Result<(), String> {
    let position: u64 = position.parse().map_err(|_| "MariaDB gave a binlog position that is not a number.")?;
    let answer = server.value(&format!("SELECT MASTER_POS_WAIT({}, {position}, {seconds}, {});", quote(file), quote(&copy.connection())))?;
    if answer.parse::<i64>().is_ok_and(|events| events >= 0) {
        return Ok(());
    }
    let status = replica_status(server, copy).unwrap_or_default();
    let error = ["Last_SQL_Error", "Last_IO_Error"].iter().filter_map(|name| status.get(*name)).find(|text| !text.is_empty()).cloned();
    Err(match error {
        Some(error) => format!("The database here is behind the main server and replication has stopped: {error}"),
        None => format!("The database here did not catch up with the main server within {seconds} seconds."),
    })
}

/// Ends a copy without a takeover. The site here stays as it is now, and
/// can be written to again.
pub(crate) fn remove(store: &Store, server: &Server, id: &str, runtime: &Runtime) -> Result<(), String> {
    check_id(id)?;
    let Some(copy) = store.read::<Copy>("copies", id) else {
        let _ = fs::remove_file(key_path(store, id));
        return Ok(());
    };
    if copy.phase == Phase::Promoting {
        return Err("The takeover is running; wait until it has finished.".into());
    }
    if copy.phase != Phase::Promoted {
        close_tunnel(runtime);
        let _work = lock(&runtime.work);
        finish(store, server, &copy)?;
        store.remove("copies", id);
        // A tunnel the worker opened in between has nothing left to serve.
        close_tunnel(runtime);
        return config::write(store, server);
    }
    store.remove("copies", id);
    Ok(())
}

pub(crate) fn status(store: &Store, server: &Server, id: &str) -> Result<Value, String> {
    check_id(id)?;
    let copy: Copy = store.read("copies", id).ok_or("This standby copy does not exist on this server.")?;
    let running = copy.phase == Phase::Running;
    let replica = if running && !copy.databases.is_empty() { replica_status(server, &copy).ok() } else { None };
    let answers = running && main_answers(&copy);
    Ok(json!({
        "phase": copy.phase,
        "complete": copy.complete,
        "connected": answers,
        "connection_error": (running && !answers).then(|| tunnel_error(store, &copy)),
        "database": replica.map(|row| database_status(&row)),
        "files_at": copy.files_at,
        "files_warning": copy.files_warning,
        "error": copy.error,
        "promoted_at": copy.promoted_at,
    }))
}

fn database_status(row: &std::collections::BTreeMap<String, String>) -> Value {
    let field = |name: &str| row.get(name).map(String::as_str).unwrap_or_default();
    let running = field("Slave_IO_Running") == "Yes" && field("Slave_SQL_Running") == "Yes";
    let error = [field("Last_SQL_Error"), field("Last_IO_Error")].into_iter().find(|text| !text.is_empty());
    json!({
        "running": running,
        "lag_seconds": field("Seconds_Behind_Master").parse::<u64>().ok(),
        // Not while it is only waiting for the main server to come back.
        "broken": !field("Last_SQL_Error").is_empty() || field("Last_IO_Errno") == "1236",
        "error": error,
    })
}

pub(crate) type Shared = Arc<Runtime>;

#[cfg(test)]
mod tests;
