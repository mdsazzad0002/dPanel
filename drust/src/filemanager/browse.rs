use std::ffi::OsString;
use std::fs;
use std::io::ErrorKind;
use std::path::Path;
use std::sync::Arc;
use std::time::UNIX_EPOCH;

use crate::api::{ApiResponse, ApiState, check_token};
use crate::platform::{self, fs::mode_string};
use axum::{
    extract::{Json, State},
    http::HeaderMap,
    response::{IntoResponse, Response},
};
use serde::{Deserialize, Serialize};

use super::common::{ensure_canonical_inside_home, validate_account, validate_user_path};

#[derive(Deserialize)]
pub(crate) struct Request {
    username: String,
    base_path: String,
    path: Option<String>,
    show_hidden: Option<bool>,
    /// Entries per page. Left out, the whole folder is listed.
    per_page: Option<usize>,
    page: Option<usize>,
    /// name (default), type, size or modified.
    sort: Option<String>,
    descending: Option<bool>,
}

#[derive(Serialize)]
struct Item {
    name: String,
    path: String,
    #[serde(rename = "type")]
    kind: String,
    size: Option<u64>,
    modified_at: Option<u64>,
    permissions: String,
}

#[derive(Serialize)]
struct TreeNode {
    name: String,
    path: String,
    #[serde(rename = "hasChildren")]
    has_children: bool,
    children: Vec<TreeNode>,
}

fn directory_tree(
    base: &std::path::Path,
    relative: &str,
    active: &str,
    show_hidden: bool,
) -> Result<Vec<TreeNode>, String> {
    let directory = if relative.is_empty() {
        base.to_path_buf()
    } else {
        base.join(relative)
    };
    let mut nodes = Vec::new();
    for entry in fs::read_dir(directory).map_err(|e| format!("Cannot build folder tree: {e}"))? {
        let entry = entry.map_err(|e| format!("Cannot read folder tree entry: {e}"))?;
        let name = entry.file_name().to_string_lossy().to_string();
        if (!show_hidden && name.starts_with('.'))
            || !entry.file_type().map_err(|e| e.to_string())?.is_dir()
        {
            continue;
        }
        let path = if relative.is_empty() {
            name.clone()
        } else {
            format!("{relative}/{name}")
        };
        let has_children = fs::read_dir(entry.path())
            .ok()
            .map(|entries| {
                entries
                    .filter_map(Result::ok)
                    .any(|child| child.file_type().map(|kind| kind.is_dir()).unwrap_or(false))
            })
            .unwrap_or(false);
        let active_branch = active == path || active.starts_with(&(path.clone() + "/"));
        let children = if active_branch {
            directory_tree(base, &path, active, show_hidden)?
        } else {
            Vec::new()
        };
        nodes.push(TreeNode {
            name,
            path,
            has_children,
            children,
        });
    }
    nodes.sort_by(|a, b| a.name.to_lowercase().cmp(&b.name.to_lowercase()));
    Ok(nodes)
}

struct Listing {
    items: Vec<Item>,
    total: usize,
    page: usize,
    last_page: usize,
}

struct Entry {
    name: String,
    file_name: OsString,
    is_dir: bool,
    /// Size or modification time, when the listing is ordered by it.
    rank: u64,
}

fn modified_secs(metadata: &fs::Metadata) -> Option<u64> {
    metadata
        .modified()
        .ok()
        .and_then(|time| time.duration_since(UNIX_EPOCH).ok())
        .map(|duration| duration.as_secs())
}

/// One page of a folder, folders first.
///
/// Names and kinds come from the directory itself, so ordering by name or
/// type only inspects the files on the requested page. Ordering by size or
/// date has to inspect them all. A page past the end becomes the last one.
fn list_items(directory: &Path, relative: &str, request: &Request) -> Result<Listing, String> {
    let show_hidden = request.show_hidden.unwrap_or(false);
    let sort = request.sort.as_deref().unwrap_or("name");
    let descending = request.descending.unwrap_or(false);

    let mut entries = Vec::new();
    for entry in fs::read_dir(directory).map_err(|e| format!("Cannot read directory: {e}"))? {
        let entry = entry.map_err(|e| format!("Cannot read directory entry: {e}"))?;
        let file_name = entry.file_name();
        let name = file_name.to_string_lossy().to_string();
        if !show_hidden && name.starts_with('.') {
            continue;
        }
        let kind = match entry.file_type() {
            Ok(kind) => kind,
            Err(e) if e.kind() == ErrorKind::NotFound => continue,
            Err(e) => return Err(format!("Cannot inspect {name}: {e}")),
        };
        if kind.is_symlink() {
            continue;
        }
        let is_dir = kind.is_dir();
        let rank = match sort {
            "size" if is_dir => 0,
            "size" | "modified" => match fs::symlink_metadata(entry.path()) {
                Ok(metadata) if sort == "size" => metadata.len(),
                Ok(metadata) => modified_secs(&metadata).unwrap_or(0),
                Err(e) if e.kind() == ErrorKind::NotFound => continue,
                Err(e) => return Err(format!("Cannot inspect {name}: {e}")),
            },
            _ => 0,
        };
        entries.push(Entry { name, file_name, is_dir, rank });
    }

    entries.sort_by_cached_key(|entry| {
        let name = entry.name.to_lowercase();
        let extension = match name.rsplit_once('.') {
            Some((_, extension)) if sort == "type" && !entry.is_dir => extension.to_string(),
            _ => String::new(),
        };
        (entry.is_dir, entry.rank, extension, name)
    });
    // Ascending leaves files before folders; the two halves are put back in
    // order after the direction is applied to each.
    let files = entries.partition_point(|entry| !entry.is_dir);
    if descending {
        entries[..files].reverse();
        entries[files..].reverse();
    }
    entries.rotate_left(files);

    let total = entries.len();
    let per_page = request.per_page.unwrap_or(total).max(1);
    let last_page = total.div_ceil(per_page).max(1);
    let page = request.page.unwrap_or(1).clamp(1, last_page);

    let mut items = Vec::new();
    for entry in entries.into_iter().skip((page - 1) * per_page).take(per_page) {
        let Entry { name, file_name, .. } = entry;
        // A file deleted since the folder was read is simply not listed.
        let metadata = match fs::symlink_metadata(directory.join(&file_name)) {
            Ok(metadata) => metadata,
            Err(e) if e.kind() == ErrorKind::NotFound => continue,
            Err(e) => return Err(format!("Cannot inspect {name}: {e}")),
        };
        if metadata.file_type().is_symlink() {
            continue;
        }
        let is_dir = metadata.is_dir();
        items.push(Item {
            path: if relative.is_empty() {
                name.clone()
            } else {
                format!("{relative}/{name}")
            },
            name,
            kind: if is_dir { "dir".into() } else { "file".into() },
            size: if is_dir { None } else { Some(metadata.len()) },
            modified_at: modified_secs(&metadata),
            permissions: mode_string(platform::files(), &metadata).unwrap_or_default(),
        });
    }

    Ok(Listing { items, total, page, last_page })
}

fn browse(request: &Request) -> Result<serde_json::Value, String> {
    let (_, canonical_home, _) = validate_account(&request.username)?;
    let base = validate_user_path(&request.username, &request.base_path)?;
    let base = ensure_canonical_inside_home(&canonical_home, &base, "File manager root")?;
    let relative = request.path.as_deref().unwrap_or("").trim_matches('/');
    let requested = if relative.is_empty() {
        base.clone()
    } else {
        base.join(relative)
    };
    let directory = ensure_canonical_inside_home(&base, &requested, "Directory")?;
    if !directory.is_dir() {
        return Err("Requested path is not a directory.".into());
    }

    let show_hidden = request.show_hidden.unwrap_or(false);
    let listing = list_items(&directory, relative, request)?;

    serde_json::to_value(serde_json::json!({
        "current_path": relative,
        "items": listing.items,
        "total": listing.total,
        "page": listing.page,
        "last_page": listing.last_page,
        "directory_tree": directory_tree(&base, "", relative, show_hidden)?,
    }))
    .map_err(|e| e.to_string())
}

pub(crate) async fn handle(
    State(state): State<Arc<ApiState>>,
    headers: HeaderMap,
    Json(request): Json<Request>,
) -> Response {
    if let Err(error) = check_token(&state, &headers) {
        return error.into_response();
    }
    match browse(&request) {
        Ok(data) => ApiResponse::ok_data("Directory listed", data).into_response(),
        Err(error) => ApiResponse::error(&format!("Failed: {error}")).into_response(),
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    fn request(options: serde_json::Value) -> Request {
        let mut body = serde_json::json!({ "username": "u", "base_path": "/" });
        body.as_object_mut().unwrap().extend(options.as_object().unwrap().clone());
        serde_json::from_value(body).unwrap()
    }

    fn names(directory: &Path, options: serde_json::Value) -> (Vec<String>, usize, usize, usize) {
        let listing = list_items(directory, "", &request(options)).unwrap();
        let names = listing.items.into_iter().map(|item| item.name).collect();
        (names, listing.total, listing.page, listing.last_page)
    }

    fn folder() -> tempfile::TempDir {
        let dir = tempfile::tempdir().unwrap();
        fs::create_dir(dir.path().join("zoo")).unwrap();
        fs::create_dir(dir.path().join("App")).unwrap();
        fs::write(dir.path().join("b.txt"), "1").unwrap();
        fs::write(dir.path().join("A.zip"), "333").unwrap();
        fs::write(dir.path().join("c.css"), "22").unwrap();
        fs::write(dir.path().join(".env"), "").unwrap();
        dir
    }

    #[test]
    fn without_a_page_size_the_whole_folder_is_listed() {
        let dir = folder();
        let (list, total, page, last) = names(dir.path(), serde_json::json!({}));
        assert_eq!(list, ["App", "zoo", "A.zip", "b.txt", "c.css"]);
        assert_eq!((total, page, last), (5, 1, 1));
    }

    #[test]
    fn pages_cover_the_folder_and_stop_at_the_last_one() {
        let dir = folder();
        let page = |page: usize| names(dir.path(), serde_json::json!({ "per_page": 2, "page": page }));
        assert_eq!(page(1).0, ["App", "zoo"]);
        assert_eq!(page(2).0, ["A.zip", "b.txt"]);
        assert_eq!(page(3), (vec!["c.css".to_string()], 5, 3, 3));
        assert_eq!(page(99), page(3));
        assert_eq!(page(0), page(1));
    }

    #[test]
    fn ordering_applies_to_the_whole_folder_with_folders_first() {
        let dir = folder();
        let sorted = |sort: &str, descending: bool| {
            names(dir.path(), serde_json::json!({ "sort": sort, "descending": descending })).0
        };
        assert_eq!(sorted("name", true), ["zoo", "App", "c.css", "b.txt", "A.zip"]);
        assert_eq!(sorted("size", false), ["App", "zoo", "b.txt", "c.css", "A.zip"]);
        assert_eq!(sorted("size", true)[2..], ["A.zip", "c.css", "b.txt"]);
        assert_eq!(sorted("type", false)[2..], ["c.css", "b.txt", "A.zip"]);
    }

    #[test]
    fn an_empty_folder_is_one_empty_page() {
        let dir = tempfile::tempdir().unwrap();
        let result = names(dir.path(), serde_json::json!({ "per_page": 100, "page": 4 }));
        assert_eq!(result, (vec![], 0, 1, 1));
    }
}
