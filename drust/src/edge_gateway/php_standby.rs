//! Reloads a shared PHP-FPM master without holding up its sites.
//!
//! A reloading master starts no worker until its running requests have ended,
//! so one slow request keeps every site of that PHP version waiting. Instead:
//!
//! 1. a standby master starts with the new configuration, on its own sockets;
//! 2. `<dir>/<version>.active` names it, and the gateway sends new requests
//!    there;
//! 3. the main master finishes what it was doing, then reloads at once;
//! 4. the name is removed, requests go back to the main master, and the
//!    standby stops when its own requests have ended.
//!
//! Steps 3 and 4 run in the background. Whoever does them holds a lock in the
//! standby's folder; when that process dies, the drust API takes over
//! ([`spawn`]). The standby is a systemd unit of its own, so it outlives
//! both. Where it cannot run (no systemd, a customised PHP-FPM unit, short
//! memory, a gateway that does not know about it), [`reload`] returns `false`
//! and the caller reloads the usual way.

use std::{
    fs::{self, File},
    path::{Path, PathBuf},
    thread,
    time::{Duration, Instant, SystemTime, UNIX_EPOCH},
};

use tracing::{info, warn};

use super::{php, php_workers};
use crate::platform::{self, php_fpm, procfs};

/// Running requests get this long to end before a master goes anyway.
const DRAIN_LIMIT: Duration = Duration::from_secs(3600);
/// How long a reloading main master may take to come back.
const RELOAD_LIMIT: Duration = Duration::from_secs(600);
/// A gateway request that has picked a socket connects well within this.
const SETTLE: Duration = Duration::from_secs(1);
const ADOPT_EVERY: Duration = Duration::from_secs(60);
/// No second master when less than this share of RAM is available.
const MIN_FREE_PERCENT: u64 = 10;

#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub(super) enum When {
    /// Once the main master has no request left.
    Drained,
    /// Before returning: the caller needs the main master to let a pool go.
    Now,
}

fn root() -> PathBuf {
    platform::paths().run_dir().join("dpanel-php-standby")
}

fn pointer(root: &Path, version: &str) -> PathBuf {
    root.join(format!("{version}.active"))
}

fn active(root: &Path, version: &str) -> Option<String> {
    let name = fs::read_to_string(pointer(root, version)).ok()?;
    let name = name.trim();
    (version_of(name) == Some(version)).then(|| name.to_string())
}

/// `8.3` of a standby named `8.3-1796690405547`.
fn version_of(name: &str) -> Option<&str> {
    let (version, stamp) = name.split_once('-')?;
    (php::validate_php_version(version).is_ok() && !stamp.is_empty() && stamp.bytes().all(|b| b.is_ascii_digit()))
        .then_some(version)
}

fn unit_name(name: &str) -> String {
    format!("dpanel-php-standby-{name}.service")
}

/// Serialises changes of the pointers between the API and the gateway.
fn pointer_lock(root: &Path) -> Result<File, String> {
    let file = File::create(root.join("pointer.lock")).map_err(|error| error.to_string())?;
    file.lock().map_err(|error| error.to_string())?;
    Ok(file)
}

fn activate(root: &Path, version: &str, name: &str) -> Result<(), String> {
    let _lock = pointer_lock(root)?;
    let temporary = root.join(format!("{version}.active.tmp"));
    fs::write(&temporary, name)
        .and_then(|_| fs::rename(&temporary, pointer(root, version)))
        .map_err(|error| format!("cannot activate the standby: {error}"))
}

/// Sends requests back to the main master, unless a newer standby took over.
fn deactivate(root: &Path, version: &str, name: &str) {
    let Ok(_lock) = pointer_lock(root) else { return };
    if active(root, version).as_deref() == Some(name) {
        let _ = fs::remove_file(pointer(root, version));
    }
}

/// The standby's socket that stands in for main socket `name` right now.
pub(super) fn socket(version: &str, name: &str) -> Option<PathBuf> {
    socket_in(&root(), version, name)
}

fn socket_in(root: &Path, version: &str, name: &str) -> Option<PathBuf> {
    let socket = root.join(active(root, version)?).join(name);
    socket.exists().then_some(socket)
}

/// The main master's socket behind a standby socket, should the standby fail.
pub(super) fn main_socket(socket: &Path) -> Option<PathBuf> {
    socket.starts_with(root()).then(|| socket.file_name()).flatten().map(|name| php::fpm_socket(&name.to_string_lossy()))
}

/// Called by the gateway at startup: it follows the pointers.
pub(super) fn announce_gateway() {
    let root = root();
    let written = fs::create_dir_all(&root).and_then(|_| fs::write(root.join("gateway.pid"), std::process::id().to_string()));
    if let Err(error) = written {
        warn!(%error, "PHP-FPM reloads will not use a standby");
    }
}

fn gateway_follows(root: &Path) -> bool {
    fs::read_to_string(root.join("gateway.pid")).is_ok_and(|pid| {
        procfs::read_bytes(pid.trim(), "cmdline")
            .is_some_and(|command| String::from_utf8_lossy(&command).contains("edge-gateway"))
    })
}

/// The configuration of a standby in `dir`: the main one's global settings
/// and every pool, listening in `dir` under the same file name. `None` when
/// the main file has sections of its own, which this does not understand.
fn standby_config(main: &str, pools: &[String], dir: &Path) -> Option<String> {
    let mut config = String::from("[global]\n");
    for line in main.lines().map(str::trim) {
        if line.is_empty() || line.starts_with([';', '#']) || line == "[global]" {
            continue;
        }
        if line.starts_with('[') {
            return None;
        }
        let key = line.split('=').next().unwrap_or("").trim();
        if !matches!(key, "pid" | "include" | "daemonize") {
            config.push_str(line);
            config.push('\n');
        }
    }
    config.push_str("daemonize = no\n");
    for (index, pool) in pools.iter().enumerate() {
        for line in pool.lines() {
            match line.split_once('=') {
                Some((key, value)) if key.trim() == "listen" => {
                    let value = value.split(';').next().unwrap_or("").trim().trim_matches(['"', '\'']);
                    let name = match value.rsplit_once('/') {
                        Some((_, name)) => name.to_string(),
                        // A TCP port: the gateway does not use those.
                        None => format!("tcp-{index}.sock"),
                    };
                    config.push_str(&format!("listen = {}\n", dir.join(name).display()));
                }
                _ => {
                    config.push_str(line);
                    config.push('\n');
                }
            }
        }
    }
    Some(config)
}

struct Standby {
    root: PathBuf,
    version: String,
    name: String,
    /// Held while this process looks after the standby.
    _owner: File,
}

impl Standby {
    fn dir(&self) -> PathBuf {
        self.root.join(&self.name)
    }

    fn master(&self) -> Option<u32> {
        php_fpm::unit_master(&unit_name(&self.name))
    }

    fn is_active(&self) -> bool {
        active(&self.root, &self.version).as_deref() == Some(self.name.as_str())
    }

    fn start(version: &str) -> Result<Self, String> {
        let root = root();
        let fpm = php_fpm::fpm_dir(version);
        let main = fs::read_to_string(fpm.join("php-fpm.conf")).map_err(|error| error.to_string())?;
        let mut files: Vec<PathBuf> = fs::read_dir(fpm.join("pool.d"))
            .map_err(|error| error.to_string())?
            .filter_map(Result::ok)
            .map(|entry| entry.path())
            .filter(|path| path.extension().is_some_and(|extension| extension == "conf"))
            .collect();
        files.sort();
        let pools = files
            .iter()
            .map(fs::read_to_string)
            .collect::<Result<Vec<_>, _>>()
            .map_err(|error| error.to_string())?;

        let stamp = SystemTime::now().duration_since(UNIX_EPOCH).map_err(|error| error.to_string())?.as_millis();
        let name = format!("{version}-{stamp}");
        let dir = root.join(&name);
        let config = standby_config(&main, &pools, &dir).ok_or("php-fpm.conf has sections of its own")?;
        fs::create_dir(&dir).map_err(|error| error.to_string())?;
        // Locked before fpm.conf exists: `adopt` ignores a folder without it.
        let owner = File::create(dir.join("owner.lock")).map_err(|error| error.to_string())?;
        owner.lock().map_err(|error| error.to_string())?;
        let standby = Self { root, version: version.to_string(), name, _owner: owner };
        let file = dir.join("fpm.conf");
        let started = fs::write(&file, config)
            .map_err(|error| error.to_string())
            .and_then(|_| php_fpm::start_standby(&unit_name(&standby.name), version, &file))
            .and_then(|_| activate(&standby.root, version, &standby.name));
        if let Err(error) = started {
            standby.remove();
            return Err(error);
        }
        Ok(standby)
    }

    fn remove(&self) {
        php_fpm::stop_standby(&unit_name(&self.name));
        let _ = fs::remove_dir_all(self.dir());
    }

    /// Steps 3 and 4. `reloading` is the main master's [`image`] from before
    /// a reload that was already asked for.
    fn finish(self, reloading: Option<Image>) {
        let before = match reloading {
            Some(image) => image,
            None => {
                thread::sleep(SETTLE);
                let main = php_fpm::shared_master(&self.version);
                let drained = wait(DRAIN_LIMIT, || !self.is_active() || self.master().is_none() || !main.is_some_and(php_workers::master_busy));
                if !self.is_active() {
                    // A newer standby took over, and reloads the main master.
                    return self.retire();
                }
                if !drained {
                    info!(version = %self.version, "PHP requests still running after an hour; reloading PHP-FPM anyway");
                }
                let before = image(&self.version);
                if let Err(error) = php::reload_fpm_directly(&self.version) {
                    warn!(version = %self.version, %error, "PHP-FPM reload behind the standby failed");
                }
                before
            }
        };
        let sockets: Vec<PathBuf> = fs::read_dir(self.dir())
            .into_iter()
            .flatten()
            .filter_map(Result::ok)
            .map(|entry| entry.file_name().to_string_lossy().into_owned())
            .filter(|name| name.ends_with(".sock") && !name.starts_with("tcp-"))
            .map(|name| php::fpm_socket(&name))
            .collect();
        let back = wait(RELOAD_LIMIT, || {
            !self.is_active()
                || self.master().is_none()
                || (image(&self.version).is_some_and(|now| Some(now) != before) && sockets.iter().all(|socket| socket.exists()))
        });
        if back {
            info!(version = %self.version, "PHP-FPM reloaded behind a standby");
        } else {
            warn!(version = %self.version, "PHP-FPM did not come back after its reload");
        }
        self.retire();
    }

    fn retire(self) {
        deactivate(&self.root, &self.version, &self.name);
        thread::sleep(SETTLE);
        wait(DRAIN_LIMIT, || !self.master().is_some_and(php_workers::master_busy));
        self.remove();
    }
}

type Image = Option<(u32, Vec<u8>)>;

/// Tells one run of the main master from the next. A reload keeps the
/// process and replaces its program, which gets new random addresses.
fn image(version: &str) -> Image {
    let pid = php_fpm::shared_master(version)?;
    Some((pid, procfs::read_bytes(&pid.to_string(), "auxv")?))
}

/// Polls until `done` holds twice in a row: a pool with no worker yet needs a
/// moment to start one for a request that is waiting.
fn wait(limit: Duration, mut done: impl FnMut() -> bool) -> bool {
    let started = Instant::now();
    let mut seen = false;
    while started.elapsed() < limit {
        let now = done();
        if now && seen {
            return true;
        }
        seen = now;
        let slow = started.elapsed() > Duration::from_secs(10);
        thread::sleep(Duration::from_millis(if slow && !seen { 1000 } else { 100 }));
    }
    false
}

/// Reloads this version's shared master behind a standby. `false`: not
/// possible here, nothing was changed, and the caller has to reload it.
pub(super) fn reload(version: &str, when: When) -> bool {
    if platform::current().os() != platform::Os::Linux || php::validate_php_version(version).is_err() {
        return false;
    }
    let total = php_workers::meminfo_kb("MemTotal:");
    if !gateway_follows(&root())
        || php_workers::meminfo_kb("MemAvailable:") < total * MIN_FREE_PERCENT / 100
        || !php_fpm::standby_supported(version)
    {
        return false;
    }
    crate::php_config::ensure_graceful_reload(version);
    php::quarantine_orphan_pools(&php_fpm::fpm_dir(version).join("pool.d"));
    let standby = match Standby::start(version) {
        Ok(standby) => standby,
        Err(error) => {
            warn!(version, %error, "no PHP-FPM standby; reloading directly");
            return false;
        }
    };
    let reloading = (when == When::Now).then(|| {
        let before = image(version);
        if let Err(error) = php::reload_fpm_directly(version) {
            warn!(version, %error, "PHP-FPM reload behind the standby failed");
        }
        before
    });
    thread::spawn(move || standby.finish(reloading));
    true
}

/// Looks after standbys whose process died before it was done with them.
pub fn spawn() {
    if platform::current().os() != platform::Os::Linux {
        return;
    }
    thread::spawn(|| {
        loop {
            for standby in adopt(&root()) {
                info!(version = %standby.version, "taking over a PHP-FPM standby");
                thread::spawn(move || standby.finish(None));
            }
            thread::sleep(ADOPT_EVERY);
        }
    });
}

fn adopt(root: &Path) -> Vec<Standby> {
    let Ok(entries) = fs::read_dir(root) else { return Vec::new() };
    entries
        .filter_map(Result::ok)
        .filter_map(|entry| {
            let name = entry.file_name().to_string_lossy().into_owned();
            let version = version_of(&name)?.to_string();
            if !entry.path().join("fpm.conf").is_file() {
                return None;
            }
            let owner = File::open(entry.path().join("owner.lock")).ok()?;
            owner.try_lock().ok()?;
            Some(Standby { root: root.to_path_buf(), version, name, _owner: owner })
        })
        .collect()
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn the_standby_has_every_pool_on_its_own_sockets() {
        let main = "; comment\n[global]\npid = /run/php/main.pid\nerror_log = /var/log/php.log\ninclude=/etc/php/8.3/fpm/pool.d/*.conf\n";
        let pools = vec![
            "[shop]\nuser = shop\nlisten = /run/php/dpanel-shop-php8.3.sock\nlisten.mode = 0660\npm.max_children = 7".to_string(),
            "[other]\nlisten = 127.0.0.1:9000\n".to_string(),
        ];
        let config = standby_config(main, &pools, Path::new("/run/s/8.3-1")).unwrap().replace('\\', "/");
        assert!(config.starts_with("[global]\nerror_log = /var/log/php.log\ndaemonize = no\n[shop]\n"));
        assert!(config.contains("listen = /run/s/8.3-1/dpanel-shop-php8.3.sock\nlisten.mode = 0660\npm.max_children = 7\n[other]\n"));
        assert!(config.contains("listen = /run/s/8.3-1/tcp-1.sock\n"));
        assert!(!config.contains("/run/php/") && !config.contains("pool.d") && !config.contains(":9000"));
        assert!(standby_config("[global]\n[www]\n", &[], Path::new("/run/s")).is_none());
    }

    #[test]
    fn requests_follow_the_newest_standby_until_it_is_done() {
        let root = tempfile::tempdir().unwrap();
        let root = root.path();
        for name in ["8.3-1", "8.3-2"] {
            fs::create_dir(root.join(name)).unwrap();
            fs::write(root.join(name).join("a.sock"), "").unwrap();
        }
        assert_eq!(socket_in(root, "8.3", "a.sock"), None);
        activate(root, "8.3", "8.3-1").unwrap();
        assert_eq!(socket_in(root, "8.3", "a.sock"), Some(root.join("8.3-1").join("a.sock")));
        // A pool the standby does not have, and another PHP version.
        assert_eq!(socket_in(root, "8.3", "b.sock"), None);
        assert_eq!(socket_in(root, "8.4", "a.sock"), None);

        activate(root, "8.3", "8.3-2").unwrap();
        deactivate(root, "8.3", "8.3-1");
        assert_eq!(socket_in(root, "8.3", "a.sock"), Some(root.join("8.3-2").join("a.sock")));
        deactivate(root, "8.3", "8.3-2");
        assert_eq!(socket_in(root, "8.3", "a.sock"), None);
    }

    #[test]
    fn only_an_abandoned_standby_is_taken_over() {
        let root = tempfile::tempdir().unwrap();
        let dir = root.path().join("8.3-1");
        fs::create_dir(&dir).unwrap();
        let owner = File::create(dir.join("owner.lock")).unwrap();
        owner.lock().unwrap();
        fs::write(dir.join("fpm.conf"), "").unwrap();
        assert!(adopt(root.path()).is_empty());
        drop(owner);
        let adopted = adopt(root.path());
        assert_eq!(adopted.len(), 1);
        assert_eq!((adopted[0].version.as_str(), adopted[0].name.as_str()), ("8.3", "8.3-1"));
    }

    #[test]
    fn names_are_checked() {
        assert_eq!(version_of("8.3-1796690405547"), Some("8.3"));
        for name in ["8.3", "8.3-", "8.3-../x", "x-1", "../8.3-1"] {
            assert_eq!(version_of(name), None, "{name}");
        }
    }

    /// Reloads a real shared master while requests run on it. As root, with a
    /// PHP version no site uses:
    /// `DPANEL_TEST_PHP_FPM=8.4 <test binary> --ignored --nocapture a_real_master`
    #[tokio::test(flavor = "multi_thread")]
    #[ignore = "reloads a real PHP-FPM: DPANEL_TEST_PHP_FPM"]
    async fn a_real_master_reloads_without_holding_up_or_cutting_a_request() {
        use crate::platform::fastcgi::FastCgiEndpoint;

        let version = std::env::var("DPANEL_TEST_PHP_FPM").expect("DPANEL_TEST_PHP_FPM");
        let scripts = platform::paths().run_dir().join("dpanel-php-standby-test");
        fs::create_dir_all(&scripts).unwrap();
        let script = |seconds: u32| {
            let path = scripts.join(format!("wait{seconds}.php"));
            fs::write(&path, format!("<?php $e = microtime(true) + {seconds}; while (microtime(true) < $e) usleep(20000); echo 'ok';")).unwrap();
            path
        };
        let (fast, slow, medium) = (script(0), script(12), script(5));
        // Picks the socket anew, as the gateway does for each request.
        let request = |script: PathBuf| {
            let version = version.clone();
            async move {
                let socket = php::live_socket(&version, &php::fpm_socket(&format!("php{version}-fpm.sock"))).unwrap();
                let standby = socket.starts_with(root());
                let started = Instant::now();
                let body = php::run_script_for_test(&FastCgiEndpoint::Unix(socket), &script).await;
                (standby, started.elapsed(), body)
            }
        };

        // Stands in for the gateway, which this test plays.
        let mut gateway = std::process::Command::new("sh").args(["-c", "sleep 300; :", "edge-gateway"]).spawn().unwrap();
        fs::create_dir_all(root()).unwrap();
        let previous = fs::read(root().join("gateway.pid")).ok();
        fs::write(root().join("gateway.pid"), gateway.id().to_string()).unwrap();

        for (when, reloads) in [(When::Drained, 1), (When::Now, 1), (When::Drained, 2)] {
            let before = image(&version);
            let on_main = tokio::spawn(request(slow.clone()));
            tokio::time::sleep(Duration::from_secs(1)).await;
            for _ in 0..reloads {
                let version = version.clone();
                let started = Instant::now();
                assert!(tokio::task::spawn_blocking(move || reload(&version, when)).await.unwrap(), "no standby");
                println!("{when:?}: standby ready after {:?}", started.elapsed());
            }
            let on_standby = tokio::spawn(request(medium.clone()));

            let (mut count, mut by_standby, mut slowest) = (0, 0, Duration::ZERO);
            let started = Instant::now();
            while started.elapsed() < Duration::from_secs(18) {
                let (standby, took, body) = request(fast.clone()).await;
                assert_eq!(body.as_deref(), Ok("ok"));
                count += 1;
                by_standby += u32::from(standby);
                slowest = slowest.max(took);
                tokio::time::sleep(Duration::from_millis(5)).await;
            }
            let (standby, took, body) = on_main.await.unwrap();
            println!("{when:?} x{reloads}: {count} requests, {by_standby} by the standby, slowest {slowest:?}; slow one {took:?}");
            assert!(!standby && body.as_deref() == Ok("ok"), "{body:?}");
            let (standby, _, body) = on_standby.await.unwrap();
            assert!(standby && body.as_deref() == Ok("ok"), "{body:?}");
            assert!(slowest < Duration::from_secs(1) && by_standby > 0);
            assert!(image(&version) != before, "the main master did not reload");
            assert!(active(&root(), &version).is_none(), "requests still go to the standby");
            let left = || fs::read_dir(root()).unwrap().flatten().any(|entry| version_of(&entry.file_name().to_string_lossy()) == Some(version.as_str()));
            for _ in 0..100 {
                if !left() {
                    break;
                }
                tokio::time::sleep(Duration::from_millis(100)).await;
            }
            assert!(!left(), "a standby is left over");
        }

        let _ = gateway.kill();
        let _ = gateway.wait();
        let _ = match previous {
            Some(pid) => fs::write(root().join("gateway.pid"), pid),
            None => fs::remove_file(root().join("gateway.pid")),
        };
        let _ = fs::remove_dir_all(&scripts);
    }
}
