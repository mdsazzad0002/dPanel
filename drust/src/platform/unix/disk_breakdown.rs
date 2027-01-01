//! What a site account's disk use is made of: the folders and files directly
//! inside one folder of its home, each with everything below it, and the
//! largest files. Counts as `quota::bytes_owned_by` does: allocated blocks of
//! what the account owns, a hard link once, no symlink followed.

use std::{
    cmp::Reverse,
    collections::{BinaryHeap, HashSet},
    fs::{self, Metadata},
    os::unix::fs::MetadataExt,
    path::{Component, Path, PathBuf},
    time::Instant,
};

use crate::platform::{
    PlatformError,
    limits::{DiskBreakdown, DiskEntry, LargeFile},
};

const MAX_ENTRIES: usize = 500;
const MAX_FILES: usize = 25;

/// `relative` inside `home`. Refuses `..`, an absolute path and any symlink on
/// the way, so an account cannot point the walk at somebody else's folder.
fn folder_inside(home: &Path, relative: &str) -> Result<PathBuf, PlatformError> {
    let missing = || PlatformError::NotFound { what: "This folder does not exist.".into() };
    let mut folder = home.to_path_buf();
    if !folder.symlink_metadata().is_ok_and(|meta| meta.is_dir()) {
        return Err(missing());
    }
    for component in Path::new(relative).components() {
        match component {
            Component::Normal(name) => folder.push(name),
            Component::CurDir => continue,
            _ => return Err(PlatformError::PermissionDenied { what: "The folder must be inside the account's home.".into() }),
        }
        if !folder.symlink_metadata().is_ok_and(|meta| meta.is_dir()) {
            return Err(missing());
        }
    }
    Ok(folder)
}

/// Stops at `deadline`; what was counted until then comes back as not complete.
pub fn breakdown(home: &Path, relative: &str, uid: u32, deadline: Instant) -> Result<DiskBreakdown, PlatformError> {
    let folder = folder_inside(home, relative)?;
    let listing = fs::read_dir(&folder).map_err(|error| PlatformError::from_io("read the folder", error))?;
    let mut walk = Walk { home, uid, deadline, seen: HashSet::new(), largest: BinaryHeap::new(), complete: true };
    let mut entries = Vec::new();
    for entry in listing.flatten() {
        let path = entry.path();
        let Ok(meta) = path.symlink_metadata() else { continue };
        let (bytes, files) = walk.measure(&path, &meta);
        // Nothing of this account in it: not part of its use.
        if files > 0 || meta.uid() == uid {
            entries.push(DiskEntry {
                name: entry.file_name().to_string_lossy().into_owned(),
                is_dir: meta.is_dir(),
                bytes,
                files,
                modified_at: meta.mtime(),
            });
        }
    }
    entries.sort_by(|a, b| b.bytes.cmp(&a.bytes).then_with(|| a.name.cmp(&b.name)));
    let bytes = entries.iter().map(|entry| entry.bytes).sum();
    let files = entries.iter().map(|entry| entry.files).sum();
    let hidden = entries.split_off(entries.len().min(MAX_ENTRIES));
    let mut largest: Vec<_> = walk.largest.into_iter().map(|Reverse(file)| file).collect();
    largest.sort_by(|a, b| b.cmp(a));
    Ok(DiskBreakdown {
        bytes,
        files,
        complete: walk.complete,
        entries,
        hidden_entries: hidden.len(),
        hidden_bytes: hidden.iter().map(|entry| entry.bytes).sum(),
        largest_files: largest
            .into_iter()
            .map(|(bytes, path, modified_at)| LargeFile { path, bytes, modified_at })
            .collect(),
    })
}

struct Walk<'a> {
    home: &'a Path,
    uid: u32,
    deadline: Instant,
    seen: HashSet<(u64, u64)>,
    /// The smallest of the largest files on top, as `(bytes, path, modified_at)`.
    largest: BinaryHeap<Reverse<(u64, String, i64)>>,
    complete: bool,
}

impl Walk<'_> {
    /// Bytes and number of files of `path` and everything below it.
    fn measure(&mut self, path: &Path, meta: &Metadata) -> (u64, u64) {
        let (mut bytes, mut files) = self.count(path, meta);
        let mut pending = if meta.is_dir() { vec![path.to_path_buf()] } else { Vec::new() };
        while let Some(dir) = pending.pop() {
            if Instant::now() >= self.deadline {
                self.complete = false;
                break;
            }
            let Ok(listing) = fs::read_dir(&dir) else { continue };
            for entry in listing.flatten() {
                let path = entry.path();
                let Ok(meta) = path.symlink_metadata() else { continue };
                let (own_bytes, own_files) = self.count(&path, &meta);
                bytes += own_bytes;
                files += own_files;
                if meta.is_dir() {
                    pending.push(path);
                }
            }
        }
        (bytes, files)
    }

    fn count(&mut self, path: &Path, meta: &Metadata) -> (u64, u64) {
        if meta.uid() != self.uid || (meta.nlink() > 1 && !meta.is_dir() && !self.seen.insert((meta.dev(), meta.ino()))) {
            return (0, 0);
        }
        let bytes = meta.blocks().saturating_mul(512);
        if meta.is_dir() {
            return (bytes, 0);
        }
        let is_large = self.largest.len() < MAX_FILES || self.largest.peek().is_some_and(|Reverse(least)| bytes > least.0);
        if meta.is_file() && bytes > 0 && is_large {
            let relative = path.strip_prefix(self.home).unwrap_or(path).to_string_lossy().into_owned();
            self.largest.push(Reverse((bytes, relative, meta.mtime())));
            if self.largest.len() > MAX_FILES {
                self.largest.pop();
            }
        }
        (bytes, 1)
    }
}

#[cfg(test)]
mod tests {
    use super::*;
    use std::time::Duration;

    fn soon() -> Instant {
        Instant::now() + Duration::from_secs(30)
    }

    fn home() -> (tempfile::TempDir, u32) {
        let home = tempfile::tempdir().unwrap();
        fs::create_dir_all(home.path().join("public_html/storage")).unwrap();
        fs::write(home.path().join("public_html/storage/app.log"), vec![7u8; 512 * 1024]).unwrap();
        fs::write(home.path().join("public_html/index.php"), vec![7u8; 8 * 1024]).unwrap();
        fs::write(home.path().join("backup.zip"), vec![7u8; 64 * 1024]).unwrap();
        let uid = home.path().metadata().unwrap().uid();
        (home, uid)
    }

    #[test]
    fn lists_what_is_in_a_folder_largest_first_with_everything_below_it() {
        let (home, uid) = home();

        let top = breakdown(home.path(), "", uid, soon()).unwrap();

        let names: Vec<_> = top.entries.iter().map(|entry| (entry.name.as_str(), entry.is_dir, entry.files)).collect();
        assert_eq!(names, [("public_html", true, 2), ("backup.zip", false, 1)]);
        assert!(top.entries[0].bytes >= 520 * 1024);
        assert_eq!(top.bytes, top.entries.iter().map(|entry| entry.bytes).sum::<u64>());
        assert!(top.complete);
        assert_eq!(top.largest_files[0].path, "public_html/storage/app.log");

        let inner = breakdown(home.path(), "public_html/storage", uid, soon()).unwrap();
        assert_eq!(inner.entries.len(), 1);
        assert_eq!(inner.largest_files[0].path, "public_html/storage/app.log");
    }

    #[test]
    fn the_home_adds_up_to_what_the_quota_counts() {
        let (home, uid) = home();
        fs::hard_link(home.path().join("backup.zip"), home.path().join("public_html/copy.zip")).unwrap();

        let top = breakdown(home.path(), "", uid, soon()).unwrap();

        assert_eq!(top.bytes, super::super::quota::bytes_owned_by(home.path(), uid));
    }

    #[test]
    fn a_path_cannot_leave_the_home() {
        let (home, uid) = home();
        let outside = tempfile::tempdir().unwrap();
        std::os::unix::fs::symlink(outside.path(), home.path().join("link")).unwrap();

        for path in ["../", "public_html/../..", "/etc", "link", "missing", "backup.zip"] {
            assert!(breakdown(home.path(), path, uid, soon()).is_err(), "{path}");
        }
    }

    #[test]
    fn another_owners_files_are_not_listed() {
        let (home, uid) = home();

        let top = breakdown(home.path(), "", uid.wrapping_add(1), soon()).unwrap();

        assert!(top.entries.is_empty() && top.largest_files.is_empty());
    }

    #[test]
    fn a_walk_that_runs_out_of_time_says_so() {
        let (home, uid) = home();

        assert!(!breakdown(home.path(), "", uid, Instant::now()).unwrap().complete);
    }
}
