use std::fs;
use std::sync::Arc;

use crate::api::{ApiState, check_token, operation_response};
use crate::app::info;
use axum::{
    extract::{Json, State},
    http::HeaderMap,
    response::{IntoResponse, Response},
};
use serde::Deserialize;

use super::common::{
    apply_owner_to_tree, copy_tree, ensure_canonical_inside_home, ensure_directory_inside_home,
    validate_account, validate_user_path,
};
use super::unzip::{ensure_tree_has_no_symlinks, replace_existing_target};

pub fn move_user_path(username: &str, source: &str, destination: &str) -> Result<(), String> {
    let (user_home, canonical_home, group) = validate_account(username)?;
    let source_path = validate_user_path(username, source)?;
    let destination_path = validate_user_path(username, destination)?;

    if source_path == user_home {
        return Err("The account home cannot be moved.".into());
    }
    if destination_path == user_home {
        return Err("The account home cannot be replaced.".into());
    }
    if source_path == destination_path {
        return Err("Source and destination are the same.".into());
    }
    if destination_path.starts_with(&source_path) {
        return Err("A path cannot be moved inside itself.".into());
    }

    ensure_canonical_inside_home(&canonical_home, &source_path, "Source")?;
    let destination_parent = destination_path
        .parent()
        .ok_or_else(|| "Destination parent is missing.".to_string())?;
    let canonical_parent = ensure_directory_inside_home(
        username,
        &group,
        &user_home,
        &canonical_home,
        destination_parent,
        "Destination",
    )?;
    if !canonical_parent.is_dir() {
        return Err("Destination parent is not a folder.".into());
    }
    let source_is_dir = fs::symlink_metadata(&source_path)
        .map_err(|e| format!("failed to inspect {}: {e}", source_path.display()))?
        .is_dir();
    // An existing target is replaced. A folder moved onto a folder can't be
    // renamed over it, so merge it in (same-named files overwritten) and then
    // drop the source.
    if replace_existing_target(&destination_path, source_is_dir)? {
        ensure_tree_has_no_symlinks(&destination_path)?;
        copy_tree(&source_path, &destination_path).map_err(|e| {
            format!(
                "failed to move {} to {}: {e}",
                source_path.display(),
                destination_path.display()
            )
        })?;
        apply_owner_to_tree(username, &group, &destination_path)?;
        fs::remove_dir_all(&source_path)
            .map_err(|e| format!("failed to remove {}: {e}", source_path.display()))?;
    } else {
        fs::rename(&source_path, &destination_path).map_err(|e| {
            format!(
                "failed to move {} to {}: {}",
                source_path.display(),
                destination_path.display(),
                crate::platform::fs::describe(&e)
            )
        })?;
    }
    info(&format!(
        "path moved: {} -> {}",
        source_path.display(),
        destination_path.display()
    ));
    Ok(())
}

#[derive(Deserialize)]
pub(crate) struct Request {
    username: String,
    source: String,
    destination: String,
}

pub(crate) async fn handle(
    State(state): State<Arc<ApiState>>,
    headers: HeaderMap,
    Json(request): Json<Request>,
) -> Response {
    if let Err(error) = check_token(&state, &headers) {
        return error.into_response();
    }
    operation_response(
        move_user_path(&request.username, &request.source, &request.destination),
        "Path moved",
    )
}

/// Moves a website folder from one account's home into another's, for a site
/// that gets an account of its own. A rename, so even a large site moves at
/// once; only across filesystems is it copied and the source removed. The
/// moved tree then belongs to the new account.
pub fn move_between_accounts(
    from_user: &str,
    source: &str,
    to_user: &str,
    destination: &str,
) -> Result<(), String> {
    if from_user == to_user {
        return Err("Both accounts are the same; use a plain move.".into());
    }
    let (from_home, from_canonical, _) = validate_account(from_user)?;
    let (to_home, to_canonical, to_group) = validate_account(to_user)?;
    let source_path = validate_user_path(from_user, source)?;
    let destination_path = validate_user_path(to_user, destination)?;

    if source_path == from_home {
        return Err("The account home cannot be moved.".into());
    }
    if destination_path == to_home {
        return Err("The account home cannot be replaced.".into());
    }
    let canonical_source = ensure_canonical_inside_home(&from_canonical, &source_path, "Source")?;
    if canonical_source == from_canonical {
        return Err("The account home cannot be moved.".into());
    }
    let metadata = fs::symlink_metadata(&source_path)
        .map_err(|e| format!("failed to inspect {}: {e}", source_path.display()))?;
    if metadata.file_type().is_symlink() || !metadata.is_dir() {
        return Err("Only a folder can be moved to another account.".into());
    }
    // Links inside (node_modules/.bin, storage links) move as they are: the
    // ownership walk below uses lchown and never follows one.

    let destination_parent = destination_path
        .parent()
        .ok_or_else(|| "Destination parent is missing.".to_string())?;
    ensure_directory_inside_home(to_user, &to_group, &to_home, &to_canonical, destination_parent, "Destination")?;

    // A fresh account's empty public_html makes way; anything with files in
    // it is never overwritten.
    match fs::symlink_metadata(&destination_path) {
        Ok(existing) => {
            let empty = existing.is_dir()
                && !existing.file_type().is_symlink()
                && fs::read_dir(&destination_path).map_err(|e| e.to_string())?.next().is_none();
            if !empty {
                return Err(format!("{} already exists and is not empty.", destination_path.display()));
            }
            fs::remove_dir(&destination_path).map_err(|e| e.to_string())?;
        }
        Err(e) if e.kind() == std::io::ErrorKind::NotFound => {}
        Err(e) => return Err(e.to_string()),
    }

    if let Err(error) = fs::rename(&source_path, &destination_path) {
        // EXDEV: the homes are on different filesystems.
        if error.raw_os_error() != Some(18) {
            return Err(format!(
                "failed to move {} to {}: {}",
                source_path.display(),
                destination_path.display(),
                crate::platform::fs::describe(&error)
            ));
        }
        copy_tree(&source_path, &destination_path)?;
        fs::remove_dir_all(&source_path)
            .map_err(|e| format!("failed to remove {}: {e}", source_path.display()))?;
    }
    apply_owner_to_tree(to_user, &to_group, &destination_path)?;

    info(&format!(
        "path moved between accounts: {from_user}:{} -> {to_user}:{}",
        source_path.display(),
        destination_path.display()
    ));
    Ok(())
}

#[derive(Deserialize)]
pub(crate) struct AccountMoveRequest {
    from_user: String,
    source: String,
    to_user: String,
    destination: String,
}

pub(crate) async fn handle_account_move(
    State(state): State<Arc<ApiState>>,
    headers: HeaderMap,
    Json(request): Json<AccountMoveRequest>,
) -> Response {
    if let Err(error) = check_token(&state, &headers) {
        return error.into_response();
    }
    let result = tokio::task::spawn_blocking(move || {
        move_between_accounts(&request.from_user, &request.source, &request.to_user, &request.destination)
    })
    .await
    .unwrap_or_else(|e| Err(e.to_string()));
    operation_response(result, "Folder moved to the other account")
}
