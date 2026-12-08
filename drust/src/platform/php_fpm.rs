//! Where Debian/Ubuntu's PHP-FPM keeps its files (`ondrej/php` layout), for
//! the worker overview and limits. Only Linux servers run PHP-FPM; on other
//! systems these paths simply do not exist.

use std::{
    path::{Path, PathBuf},
    process::Command,
};

/// `/etc/php`, one folder per installed version.
pub fn config_root() -> &'static Path {
    Path::new("/etc/php")
}

/// `/etc/php/<version>/fpm`.
pub fn fpm_dir(version: &str) -> PathBuf {
    config_root().join(version).join("fpm")
}

/// The version in a path such as a master's `(/etc/php/8.3/fpm/php-fpm.conf)`.
pub fn version_in_text(text: &str) -> Option<&str> {
    const MARKER: &str = "/etc/php/";
    let rest = &text[text.find(MARKER)? + MARKER.len()..];
    rest.split('/').next()
}

/// The shared master's error log.
pub fn shared_log(version: &str) -> PathBuf {
    PathBuf::from(format!("/var/log/php{version}-fpm.log"))
}

/// A dedicated master's error log.
pub fn dedicated_log(owner: &str, version: &str) -> PathBuf {
    PathBuf::from(format!("/var/log/php{version}-fpm-dpanel-{owner}.log"))
}

/// `php-fpm<version>`, for `-t` config tests.
pub fn binary(version: &str) -> PathBuf {
    PathBuf::from(format!("/usr/sbin/php-fpm{version}"))
}

fn unit_properties(unit: &str, names: &str) -> Option<String> {
    let output = Command::new("systemctl").args(["show", unit, "-p", names]).output().ok()?;
    output.status.success().then(|| String::from_utf8_lossy(&output.stdout).into_owned())
}

/// The master process of a running PHP-FPM unit.
pub fn unit_master(unit: &str) -> Option<u32> {
    let properties = unit_properties(unit, "MainPID")?;
    properties.trim().strip_prefix("MainPID=")?.parse().ok().filter(|pid| *pid != 0)
}

pub fn shared_master(version: &str) -> Option<u32> {
    unit_master(&format!("php{version}-fpm.service"))
}

/// Whether a second master would run sites the way the shared one does: the
/// shared one is up, and nobody changed its unit (environment, private /tmp).
pub fn standby_supported(version: &str) -> bool {
    let unit = format!("php{version}-fpm.service");
    shared_master(version).is_some()
        && unit_properties(&unit, "PrivateTmp,DropInPaths,FragmentPath").is_some_and(|properties| stock_unit(&unit, &properties))
}

fn stock_unit(unit: &str, properties: &str) -> bool {
    !properties.lines().any(|line| line == "PrivateTmp=yes")
        && !properties.contains(&format!("/{unit}.d/"))
        && !properties.contains("FragmentPath=/etc/")
}

/// Starts a PHP-FPM master as a unit of its own and returns once it is
/// ready. The sandbox is the one of Debian's `php<v>-fpm.service`.
pub fn start_standby(unit: &str, version: &str, config: &Path) -> Result<(), String> {
    let output = Command::new("systemd-run")
        .args(["--quiet", "--collect", "--unit", unit])
        .arg(format!("--description=PHP {version} standby while PHP-FPM reloads"))
        .args(
            [
                "Type=notify",
                "TimeoutStartSec=15",
                // SIGQUIT to the master alone: let running requests end.
                "KillMode=mixed",
                "KillSignal=SIGQUIT",
                "TimeoutStopSec=40",
                "ProtectSystem=full",
                "PrivateDevices=true",
                "ProtectKernelModules=true",
                "ProtectKernelTunables=true",
                "ProtectControlGroups=true",
                "RestrictRealtime=true",
                "RestrictAddressFamilies=AF_INET AF_INET6 AF_NETLINK AF_UNIX",
                "RestrictNamespaces=true",
            ]
            .iter()
            .flat_map(|property| ["-p", property]),
        )
        .arg(binary(version))
        .args(["--nodaemonize", "--fpm-config"])
        .arg(config)
        .output()
        .map_err(|error| format!("cannot run systemd-run: {error}"))?;
    if output.status.success() {
        Ok(())
    } else {
        Err(String::from_utf8_lossy(&output.stderr).trim().to_string())
    }
}

pub fn stop_standby(unit: &str) {
    let _ = Command::new("systemctl").args(["stop", unit]).output();
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn a_customised_unit_gets_no_standby() {
        let unit = "php8.3-fpm.service";
        let stock = "PrivateTmp=no\nFragmentPath=/usr/lib/systemd/system/php8.3-fpm.service\nDropInPaths=\n";
        assert!(stock_unit(unit, stock));
        assert!(!stock_unit(unit, &stock.replace("PrivateTmp=no", "PrivateTmp=yes")));
        assert!(!stock_unit(unit, &stock.replace("DropInPaths=", "DropInPaths=/etc/systemd/system/php8.3-fpm.service.d/env.conf")));
        assert!(!stock_unit(unit, &stock.replace("/usr/lib/", "/etc/")));
    }
}
