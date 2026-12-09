use crate::api::{ApiResponse, ApiState, check_token};
use axum::{
    Router,
    extract::{Json, State},
    http::HeaderMap,
    response::{IntoResponse, Response},
    routing::post,
};
use serde::Deserialize;
use std::{
    fs,
    path::PathBuf,
    sync::Arc,
    time::{SystemTime, UNIX_EPOCH},
};

pub fn routes() -> Router<Arc<ApiState>> {
    Router::new().route("/api/v1/website/redis-config", post(handle))
}

#[derive(Deserialize)]
struct Request {
    action: String,
    site_owner: String,
    framework: String,
    config_path: String,
    prefix: Option<String>,
    host: Option<String>,
    port: Option<u16>,
    database: Option<u8>,
    /// Per-website Redis ACL credentials, when the panel could provision them.
    /// Absent means the website stays on the shared unauthenticated
    /// connection; the config file then says so rather than keeping a stale
    /// user that no longer exists on the server.
    username: Option<String>,
    password: Option<String>,
    backup_path: Option<String>,
}

async fn handle(
    State(state): State<Arc<ApiState>>,
    headers: HeaderMap,
    Json(req): Json<Request>,
) -> Response {
    if let Err(e) = check_token(&state, &headers) {
        return e.into_response();
    }
    match execute(&req) {
        Ok(data) => ApiResponse::ok_data("Redis configuration updated", data).into_response(),
        Err(e) => ApiResponse::error(&e).into_response(),
    }
}

fn safe_path(value: &str, owner: &str) -> Result<PathBuf, String> {
    if owner.is_empty()
        || !owner
            .chars()
            .all(|c| c.is_ascii_alphanumeric() || c == '_' || c == '-')
    {
        return Err("invalid site owner".into());
    }
    let path = PathBuf::from(value);
    if !path.starts_with(crate::platform::paths().site_home(owner))
        || path
            .components()
            .any(|c| matches!(c, std::path::Component::ParentDir))
    {
        return Err("config path is outside website home".into());
    }
    Ok(path)
}

fn execute(req: &Request) -> Result<serde_json::Value, String> {
    let path = safe_path(&req.config_path, &req.site_owner)?;
    if req.action == "rollback" {
        let backup = safe_path(
            req.backup_path.as_deref().ok_or("missing backup path")?,
            &req.site_owner,
        )?;
        if !backup.is_file() {
            return Err("backup file not found".into());
        }
        fs::copy(&backup, &path).map_err(|e| format!("restore failed: {e}"))?;
        return Ok(serde_json::json!({"config_path": path, "backup_path": backup}));
    }
    if req.action != "apply" {
        return Err("invalid action".into());
    }
    if !path.is_file() {
        return Err("configuration file not found".into());
    }
    let expected = if matches!(req.framework.as_str(), "laravel" | "codeigniter4") {
        ".env"
    } else if req.framework == "wordpress" {
        "wp-config.php"
    } else if req.framework == "codeigniter3" {
        "config.php"
    } else {
        return Err("unsupported framework".into());
    };
    if path.file_name().and_then(|v| v.to_str()) != Some(expected) {
        return Err("configuration filename does not match framework".into());
    }
    let original = fs::read_to_string(&path).map_err(|e| format!("read failed: {e}"))?;
    let stamp = SystemTime::now()
        .duration_since(UNIX_EPOCH)
        .map_err(|e| e.to_string())?
        .as_secs();
    let backup = path.with_file_name(format!("{expected}.dpanel-redis-{stamp}.bak"));
    fs::copy(&path, &backup).map_err(|e| format!("backup failed: {e}"))?;
    let prefix = req.prefix.as_deref().ok_or("missing prefix")?;
    let host = req.host.as_deref().unwrap_or("127.0.0.1");
    let port = req.port.unwrap_or(6379);
    let db = req.database.unwrap_or(1);
    let credentials = match (req.username.as_deref(), req.password.as_deref()) {
        (Some(user), Some(pass)) if !user.is_empty() && !pass.is_empty() => Some((user, pass)),
        _ => None,
    };
    let updated = match req.framework.as_str() {
        "laravel" => update_env(original, prefix, host, port, db, credentials),
        // CodeIgniter's Redis cache config carries a password but no user
        // name, so it cannot authenticate as an ACL user; these sites stay on
        // the shared connection.
        "codeigniter4" => update_codeigniter_env(original, prefix, host, port, db),
        "codeigniter3" => update_codeigniter3(original, prefix, host, port, db),
        _ => update_wordpress(original, prefix, host, port, db, credentials)?,
    };
    fs::write(&path, updated).map_err(|e| format!("write failed: {e}"))?;
    Ok(serde_json::json!({"config_path": path, "backup_path": backup}))
}

/// Laravel puts REDIS_PREFIX on every key of the connection and CACHE_PREFIX
/// on top for cache keys, so only REDIS_PREFIX carries the website prefix:
/// setting both doubled it (`sp_x_1_sp_x_1_key`). Sessions (REDIS_DB) and the
/// cache (REDIS_CACHE_DB) share the website cache database, where the panel's
/// Redis Explorer looks; the prefix keeps websites apart within it.
fn update_env(
    mut text: String,
    prefix: &str,
    host: &str,
    port: u16,
    db: u8,
    credentials: Option<(&str, &str)>,
) -> String {
    let db = db.to_string();
    // "null" rather than an empty value: Laravel's env() reads the literal
    // null back as null, which is what its Redis connector expects when a
    // website has no user of its own. An empty string would be sent as a
    // password and rejected.
    let (user, password) = credentials.unwrap_or(("null", "null"));
    for (key, value) in [
        ("CACHE_STORE", "redis"),
        ("CACHE_DRIVER", "redis"),
        ("SESSION_DRIVER", "redis"),
        ("SESSION_CONNECTION", "default"),
        ("REDIS_CLIENT", "phpredis"),
        ("REDIS_HOST", host),
        ("REDIS_PORT", &port.to_string()),
        ("REDIS_DB", &db),
        ("REDIS_CACHE_DB", &db),
        ("REDIS_USERNAME", user),
        ("REDIS_PASSWORD", password),
        ("CACHE_PREFIX", ""),
        ("REDIS_PREFIX", prefix),
    ] {
        let line = format!("{key}={value}");
        let needle = format!("{key}=");
        if let Some(old) = text
            .lines()
            .find(|l| l.starts_with(&needle))
            .map(str::to_owned)
        {
            text = text.replacen(&old, &line, 1);
        } else {
            text.push_str(&format!("\n{line}"));
        }
    }
    text.trim_end().to_string() + "\n"
}

/// Escapes a value for a single-quoted PHP string.
fn php_single_quoted(value: &str) -> String {
    value.replace('\\', "\\\\").replace('\'', "\\'")
}

fn update_wordpress(
    text: String,
    prefix: &str,
    host: &str,
    port: u16,
    db: u8,
    credentials: Option<(&str, &str)>,
) -> Result<String, String> {
    let marker = "/* That's all, stop editing";
    // Redis Object Cache reads these two for a Redis 6 ACL user. Without
    // credentials the defines are left out entirely, so the plugin connects
    // unauthenticated as it did before.
    let auth = match credentials {
        Some((user, password)) => format!(
            "define('WP_REDIS_USERNAME', '{}');\ndefine('WP_REDIS_PASSWORD', '{}');\n",
            php_single_quoted(user),
            php_single_quoted(password)
        ),
        None => String::new(),
    };
    let block = format!(
        "// dPanel Redis configuration\ndefine('WP_REDIS_HOST', '{host}');\ndefine('WP_REDIS_PORT', {port});\ndefine('WP_REDIS_DATABASE', {db});\ndefine('WP_REDIS_PREFIX', '{prefix}');\ndefine('WP_REDIS_MAXTTL', 604800);\n{auth}"
    );
    let cleaned = text
        .lines()
        .filter(|line| {
            !line.contains("dPanel Redis configuration")
                && ![
                    "WP_REDIS_HOST",
                    "WP_REDIS_PORT",
                    "WP_REDIS_DATABASE",
                    "WP_REDIS_PREFIX",
                    "WP_REDIS_MAXTTL",
                    "WP_REDIS_USERNAME",
                    "WP_REDIS_PASSWORD",
                ]
                .iter()
                .any(|key| line.contains(key))
        })
        .collect::<Vec<_>>()
        .join("\n");
    let insert = cleaned
        .find(marker)
        .ok_or("WordPress stop-editing marker not found")?;
    Ok(format!(
        "{}{}\n{}\n",
        &cleaned[..insert],
        block,
        &cleaned[insert..]
    ))
}

fn update_codeigniter_env(mut text: String, prefix: &str, host: &str, port: u16, db: u8) -> String {
    for (key, value) in [
        ("cache.handler", "redis".to_string()),
        ("cache.backupHandler", "file".to_string()),
        ("cache.redis.host", host.to_string()),
        ("cache.redis.port", port.to_string()),
        ("cache.redis.database", db.to_string()),
        ("cache.redis.prefix", prefix.to_string()),
    ] {
        let line = format!("{key} = {value}");
        if let Some(old) = text
            .lines()
            .find(|candidate| {
                candidate
                    .trim_start_matches('#')
                    .trim_start()
                    .starts_with(&format!("{key} ="))
            })
            .map(str::to_owned)
        {
            text = text.replacen(&old, &line, 1);
        } else {
            text.push_str(&format!("\n{line}"));
        }
    }
    text.trim_end().to_string() + "\n"
}

fn update_codeigniter3(text: String, prefix: &str, host: &str, port: u16, db: u8) -> String {
    let begin = "// dPanel Redis configuration: begin";
    let end = "// dPanel Redis configuration: end";
    let mut cleaned = text.clone();
    if let (Some(start), Some(finish)) = (text.find(begin), text.find(end)) {
        let finish = finish + end.len();
        cleaned.replace_range(start..finish, "");
    }
    let escape = php_single_quoted;
    let block = format!(
        "{begin}\n$config['cache_path'] = '';\n$config['redis_default']['host'] = '{}';\n$config['redis_default']['port'] = {port};\n$config['redis_default']['database'] = {db};\n$config['redis_default']['timeout'] = 2.0;\n$config['redis_default']['prefix'] = '{}';\n{end}\n",
        escape(host),
        escape(prefix)
    );
    if let Some(position) = cleaned.rfind("?>") {
        cleaned.insert_str(position, &block);
    } else {
        if !cleaned.ends_with('\n') {
            cleaned.push('\n');
        }
        cleaned.push_str(&block);
    }
    cleaned
}

#[cfg(test)]
mod tests {
    use super::{update_env, update_wordpress};

    const WP: &str = "<?php\ndefine('DB_NAME', 'x');\n/* That's all, stop editing */\n";

    #[test]
    fn laravel_env_carries_the_prefix_once_and_one_database() {
        let out = update_env(
            "APP_NAME=x\nCACHE_STORE=database\nCACHE_PREFIX=old_\nREDIS_DB=0\n".into(),
            "sp_site_1_",
            "127.0.0.1",
            6379,
            1,
            None,
        );
        assert!(out.contains("REDIS_PREFIX=sp_site_1_\n"));
        assert!(out.contains("CACHE_PREFIX=\n"));
        assert!(out.contains("CACHE_STORE=redis\n"));
        assert!(out.contains("REDIS_DB=1\n"));
        assert!(out.contains("REDIS_CACHE_DB=1\n"));
        assert!(!out.contains("old_"));
        assert_eq!(out.matches("sp_site_1_").count(), 1);
    }

    #[test]
    fn laravel_env_without_a_user_says_null_rather_than_an_empty_password() {
        let out = update_env("APP_NAME=x\n".into(), "sp_site_1_", "127.0.0.1", 6379, 1, None);
        assert!(out.contains("REDIS_USERNAME=null\n"), "{out}");
        assert!(out.contains("REDIS_PASSWORD=null\n"), "{out}");
    }

    #[test]
    fn laravel_env_replaces_an_earlier_password_with_the_website_user() {
        let out = update_env(
            "REDIS_USERNAME=null\nREDIS_PASSWORD=stale\n".into(),
            "sp_site_1_",
            "127.0.0.1",
            6379,
            1,
            Some(("sp_site_1", "s3cret")),
        );
        assert!(out.contains("REDIS_USERNAME=sp_site_1\n"), "{out}");
        assert!(out.contains("REDIS_PASSWORD=s3cret\n"), "{out}");
        assert!(!out.contains("stale"), "{out}");
    }

    #[test]
    fn wordpress_gets_the_acl_user_and_drops_a_previous_one() {
        let first = update_wordpress(
            WP.into(),
            "sp_site_1_",
            "127.0.0.1",
            6379,
            1,
            Some(("sp_site_1", "s3cret")),
        )
        .unwrap();
        assert!(
            first.contains("define('WP_REDIS_USERNAME', 'sp_site_1');"),
            "{first}"
        );
        assert!(
            first.contains("define('WP_REDIS_PASSWORD', 's3cret');"),
            "{first}"
        );

        // Reapplying without credentials must leave no stale user behind.
        let second = update_wordpress(first, "sp_site_1_", "127.0.0.1", 6379, 1, None).unwrap();
        assert!(!second.contains("WP_REDIS_USERNAME"), "{second}");
        assert!(!second.contains("s3cret"), "{second}");
        assert!(second.contains("define('WP_REDIS_PREFIX', 'sp_site_1_');"), "{second}");
        assert_eq!(second.matches("WP_REDIS_HOST").count(), 1, "{second}");
    }

    #[test]
    fn wordpress_credentials_cannot_break_out_of_the_php_string() {
        let out = update_wordpress(
            WP.into(),
            "sp_site_1_",
            "127.0.0.1",
            6379,
            1,
            Some(("sp_site_1", "a'b\\c")),
        )
        .unwrap();
        assert!(out.contains(r"define('WP_REDIS_PASSWORD', 'a\'b\\c');"), "{out}");
    }
}
