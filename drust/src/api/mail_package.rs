//! A domain's mail as one `.tar.gz`, for moving it to another dPanel.
//!
//! Maildirs belong to site users, who can put links in them at any moment. So
//! root never opens or writes anything inside one: `find` and `tar` do, as the
//! site user, and this file only filters the tar stream between them and the
//! package. A planted link then reaches nothing its owner could not reach.

use crate::platform::{self, fs::FileMode};
use axum::{
    Router,
    extract::{Json, State},
    response::{IntoResponse, Response},
    routing::post,
};
use flate2::{Compression, read::GzDecoder, write::GzEncoder};
use serde::Deserialize;
use std::{
    collections::HashSet,
    fs::File,
    io::{Read, Write},
    path::{Component, Path, PathBuf},
    process::{Child, ChildStdin, Command, Stdio},
    sync::Arc,
};

use crate::api::{ApiResponse, ApiState, check_token};

/// The package's first entry: what the panel wrote about the mailboxes.
const MANIFEST: &str = "manifest.json";
const MAX_MANIFEST: u64 = 64 * 1024 * 1024;
/// A message renamed while it is read (a flag changed) is found again in the next round.
const ROUNDS: usize = 4;
/// What Dovecot keeps beside the messages that is worth taking: the UIDs, so
/// mail programs do not download everything again. Indexes are rebuilt.
const KEPT_FILES: &[&str] = &["dovecot-uidlist", "dovecot-keywords", "subscriptions", "maildirfolder"];

pub(crate) fn routes() -> Router<Arc<ApiState>> {
    Router::new().route("/api/v1/mail-package", post(handle))
}

#[derive(Deserialize)]
struct Request {
    /// pack | manifest | unpack
    action: String,
    /// The .tar.gz, under storage/app/migrations.
    archive: String,
    /// pack: stored in the package as it is.
    #[serde(default)]
    manifest: serde_json::Value,
    /// pack: the mailboxes to take; unpack: where each one's mail goes.
    #[serde(default)]
    mailboxes: Vec<Place>,
}

#[derive(Deserialize, Clone, Debug)]
struct Place {
    /// The part of the address before the @.
    name: String,
    mail_home: String,
    site_owner: String,
}

async fn handle(
    State(state): State<Arc<ApiState>>,
    headers: axum::http::HeaderMap,
    Json(request): Json<Request>,
) -> Response {
    if let Err(error) = check_token(&state, &headers) {
        return error.into_response();
    }
    let result = tokio::task::spawn_blocking(move || run(&request))
        .await
        .unwrap_or_else(|error| Err(format!("Mail package task failed: {error}")));
    match result {
        Ok((message, data)) => ApiResponse::ok_data(&message, data).into_response(),
        Err(error) => ApiResponse::error(&error).into_response(),
    }
}

fn run(request: &Request) -> Result<(String, serde_json::Value), String> {
    let archive = archive_path(&super::migration::root(), &request.archive)?;
    for place in &request.mailboxes {
        if !valid_name(&place.name) || !super::mailbox_storage::valid(&place.site_owner, &place.mail_home) {
            return Err(format!("Invalid mailbox {}.", place.name));
        }
    }
    let as_owner = |place: &Place, program: &str| {
        let mut command = platform::run_as(&place.site_owner, program)?;
        // find and tar stop when their user can't enter the folder they start in.
        command.current_dir("/");
        Ok(command)
    };
    match request.action.as_str() {
        "pack" => {
            let packed = pack(&archive, &request.manifest, &request.mailboxes, &as_owner);
            if packed.is_err() {
                let _ = std::fs::remove_file(&archive);
            }
            let (messages, skipped) = packed?;
            Ok((
                format!("{messages} messages packed."),
                serde_json::json!({"messages": messages, "skipped": skipped}),
            ))
        }
        "manifest" => Ok(("Manifest read.".into(), serde_json::json!({"manifest": read_manifest(&archive)?}))),
        "unpack" => {
            let messages = unpack(&archive, &request.mailboxes, &as_owner)?;
            Ok((format!("{messages} messages added."), serde_json::json!({"messages": messages})))
        }
        _ => Err("Unknown mail package action.".into()),
    }
}

/// The folder must exist already (the panel made it) and be under `root`.
fn archive_path(root: &Path, archive: &str) -> Result<PathBuf, String> {
    let root = root.canonicalize().map_err(|_| "Migration storage is unavailable.")?;
    let path = Path::new(archive);
    let parent = path
        .parent()
        .and_then(|parent| parent.canonicalize().ok())
        .filter(|parent| parent.starts_with(&root))
        .ok_or("Invalid mail package path.")?;
    let name = path.file_name().and_then(|name| name.to_str()).unwrap_or("");
    if !name.ends_with(".tar.gz") {
        return Err("Invalid mail package path.".into());
    }
    let path = parent.join(name);
    if std::fs::symlink_metadata(&path).is_ok_and(|meta| !meta.is_file()) {
        return Err("Invalid mail package path.".into());
    }
    Ok(path)
}

fn valid_name(name: &str) -> bool {
    !name.is_empty()
        && name.len() <= 128
        && name != "."
        && name != ".."
        && name.bytes().all(|c| c.is_ascii_alphanumeric() || b"._+-".contains(&c))
}

#[derive(Debug, PartialEq, Eq, Clone, Hash)]
enum Item {
    Dir,
    /// The folder and the message's name without its flags, which stay the
    /// same when it is read, flagged or moved from new/ to cur/.
    Message(String, String),
    Kept,
}

/// What a path inside a Maildir is, or nothing when it is not taken.
fn classify(path: &str, directory: bool) -> Option<Item> {
    if path.is_empty() || path.contains('\0') || !Path::new(path).components().all(|part| matches!(part, Component::Normal(_))) {
        return None;
    }
    let parts: Vec<&str> = path.split('/').collect();
    if parts.iter().any(|part| part.is_empty() || *part == ".") {
        return None;
    }
    let (name, parents) = parts.split_last()?;
    let holds_mail = |part: &&str| matches!(*part, "cur" | "new" | "tmp");
    if directory {
        return (!parents.iter().any(holds_mail)).then_some(Item::Dir);
    }
    match parents.split_last() {
        Some((&("cur" | "new"), folder)) if !folder.iter().any(holds_mail) => {
            let base = name.split(':').next().unwrap_or(name);
            // Dovecot's own temporary files begin with a dot and are never mail.
            (!base.is_empty() && !base.starts_with('.')).then(|| Item::Message(folder.join("/"), base.to_string()))
        }
        _ if parents.iter().any(holds_mail) => None,
        _ => KEPT_FILES.contains(name).then_some(Item::Kept),
    }
}

type AsOwner<'a> = &'a dyn Fn(&Place, &str) -> Result<Command, String>;

/// Every folder and file taken from a Maildir. Empty when there is no Maildir.
fn list(place: &Place, as_owner: AsOwner) -> Result<Vec<(String, Item)>, String> {
    let exists = as_owner(place, "test")?
        .args(["-d", &place.mail_home])
        .status()
        .map_err(|error| format!("Unable to look at the mailbox {}: {error}", place.name))?;
    if !exists.success() {
        return Ok(Vec::new());
    }
    // A message renamed meanwhile makes find complain; the next round has it.
    let output = as_owner(place, "find")?
        .arg(format!("{}/", place.mail_home))
        .args(["-mindepth", "1", "(", "-type", "d", "-o", "-type", "f", ")", "-printf", "%y%P\\0"])
        .output()
        .map_err(|error| format!("Unable to list the mailbox {}: {error}", place.name))?;
    if !output.status.success() && output.stdout.is_empty() && !output.stderr.is_empty() {
        return Err(format!("Unable to list the mailbox {}: {}", place.name, String::from_utf8_lossy(&output.stderr).trim()));
    }
    let mut items = Vec::new();
    for line in output.stdout.split(|byte| *byte == 0) {
        let Ok(line) = std::str::from_utf8(line) else { continue };
        let Some(path) = line.get(1..) else { continue };
        if let Some(item) = classify(path, line.starts_with('d')) {
            items.push((path.to_string(), item));
        }
    }
    // The UID lists last: one read before its messages would miss the newest.
    items.sort_by_key(|(path, item)| (matches!(item, Item::Kept), !matches!(item, Item::Dir), path.clone()));
    Ok(items)
}

/// Returns how many messages went in, and how many files could not be read.
fn pack(
    archive: &Path,
    manifest: &serde_json::Value,
    places: &[Place],
    as_owner: AsOwner,
) -> Result<(usize, usize), String> {
    let file = File::create(archive).map_err(|error| format!("Unable to create the mail package: {error}"))?;
    // Closed to others before any mail is in it.
    share_with_panel(archive);
    let mut package = tar::Builder::new(GzEncoder::new(file, Compression::fast()));
    let text = serde_json::to_vec(manifest).map_err(|error| error.to_string())?;
    let mut header = tar::Header::new_gnu();
    header.set_size(text.len() as u64);
    header.set_mode(0o600);
    package
        .append_data(&mut header, MANIFEST, text.as_slice())
        .map_err(|error| format!("Unable to write the mail package: {error}"))?;

    let mut messages = 0;
    let mut skipped = 0;
    for place in places {
        let mut taken: HashSet<String> = HashSet::new();
        let mut taken_messages: HashSet<Item> = HashSet::new();
        for round in 1..=ROUNDS {
            let wanted: Vec<String> = list(place, as_owner)?
                .into_iter()
                .filter(|(path, item)| match item {
                    Item::Message(..) => !taken_messages.contains(item),
                    _ => !taken.contains(path),
                })
                .map(|(path, _)| path)
                .collect();
            if wanted.is_empty() {
                break;
            }
            if round == ROUNDS {
                skipped += wanted.len();
                break;
            }
            copy_out(place, wanted, as_owner, &mut |path, item, entry| {
                if matches!(item, Item::Message(..)) {
                    if !taken_messages.insert(item) {
                        return Ok(());
                    }
                    messages += 1;
                }
                taken.insert(path.to_string());
                let mut header = clean_header(entry);
                package
                    .append_data(&mut header, format!("mail/{}/{path}", place.name), entry)
                    .map_err(|error| format!("Unable to pack {}: {error}", place.name))
            })?;
        }
    }
    package
        .into_inner()
        .and_then(|encoder| encoder.finish())
        .and_then(|file| file.sync_all())
        .map_err(|error| format!("Unable to finish the mail package: {error}"))?;
    Ok((messages, skipped))
}

/// `tar` reads the files as their owner; each one is passed to `each`.
fn copy_out(
    place: &Place,
    wanted: Vec<String>,
    as_owner: AsOwner,
    each: &mut dyn FnMut(&str, Item, &mut tar::Entry<'_, std::process::ChildStdout>) -> Result<(), String>,
) -> Result<(), String> {
    // Dovecot copies a message to another folder as a hard link.
    let mut child = as_owner(place, "tar")?
        .args(["-c", "-f", "-", "--format=gnu", "--no-recursion", "--hard-dereference", "-C", &place.mail_home, "--null", "--verbatim-files-from", "-T", "-"])
        .stdin(Stdio::piped())
        .stdout(Stdio::piped())
        // Files that are gone meanwhile; what is missing shows in the next list.
        .stderr(Stdio::null())
        .spawn()
        .map_err(|error| format!("Unable to read the mailbox {}: {error}", place.name))?;
    let mut names = child.stdin.take().ok_or("tar has no input.")?;
    let output = child.stdout.take().ok_or("tar has no output.")?;
    // On its own thread: tar starts writing before it has read every name.
    let feeder = std::thread::spawn(move || {
        for name in wanted {
            if names.write_all(name.as_bytes()).and_then(|()| names.write_all(b"\0")).is_err() {
                break;
            }
        }
    });
    let result = (|| {
        let mut stream = tar::Archive::new(output);
        for entry in stream.entries().map_err(|error| error.to_string())? {
            let mut entry = entry.map_err(|error| format!("Unable to read the mailbox {}: {error}", place.name))?;
            if let Some((path, item)) = entry_item(&entry) {
                each(&path, item, &mut entry)?;
            }
        }
        Ok(())
    })();
    if result.is_err() {
        let _ = child.kill();
    }
    let _ = child.wait();
    let _ = feeder.join();
    result
}

/// The path and kind of a tar entry, or nothing for links, devices and
/// anything else that does not belong in a Maildir.
fn entry_item<R: Read>(entry: &tar::Entry<'_, R>) -> Option<(String, Item)> {
    let kind = entry.header().entry_type();
    if !kind.is_file() && !kind.is_dir() {
        return None;
    }
    let path = std::str::from_utf8(&entry.path_bytes()).ok()?.trim_end_matches('/').to_string();
    let item = classify(&path, kind.is_dir())?;
    Some((path, item))
}

/// Size and time only: Dovecot shows a message's time as when it arrived.
fn clean_header<R: Read>(entry: &tar::Entry<'_, R>) -> tar::Header {
    let directory = entry.header().entry_type().is_dir();
    let mut header = tar::Header::new_gnu();
    header.set_entry_type(if directory { tar::EntryType::Directory } else { tar::EntryType::Regular });
    header.set_mode(if directory { 0o700 } else { 0o600 });
    header.set_size(if directory { 0 } else { entry.size() });
    header.set_mtime(entry.header().mtime().unwrap_or(0));
    header
}

fn read_manifest(archive: &Path) -> Result<serde_json::Value, String> {
    let unreadable = |error: std::io::Error| format!("Unreadable mail package: {error}");
    let mut package = tar::Archive::new(GzDecoder::new(File::open(archive).map_err(unreadable)?));
    let entry = package.entries().map_err(unreadable)?.next().ok_or("The mail package is empty.")?.map_err(unreadable)?;
    if entry.path_bytes().as_ref() != MANIFEST.as_bytes() || entry.size() > MAX_MANIFEST {
        return Err("This is not a mail package.".into());
    }
    serde_json::from_reader(entry.take(MAX_MANIFEST)).map_err(|error| format!("Unreadable mail package: {error}"))
}

/// One mailbox being written by `tar` as its owner.
struct Writer {
    name: String,
    child: Child,
    builder: tar::Builder<ChildStdin>,
    /// Messages and other files there already; those are never replaced.
    messages: HashSet<Item>,
    paths: HashSet<String>,
}

impl Writer {
    fn open(place: &Place, as_owner: AsOwner) -> Result<Self, String> {
        let mut messages = HashSet::new();
        let mut paths = HashSet::new();
        for (path, item) in list(place, as_owner)? {
            if matches!(item, Item::Message(..)) {
                messages.insert(item);
            } else {
                paths.insert(path);
            }
        }
        let mut child = as_owner(place, "tar")?
            .args(["-x", "-f", "-", "--skip-old-files", "--no-same-owner", "-C", &place.mail_home])
            .stdin(Stdio::piped())
            .stdout(Stdio::null())
            .stderr(Stdio::piped())
            .spawn()
            .map_err(|error| format!("Unable to write the mailbox {}: {error}", place.name))?;
        let input = child.stdin.take().ok_or("tar has no input.")?;
        Ok(Self { name: place.name.clone(), child, builder: tar::Builder::new(input), messages, paths })
    }

    fn close(self) -> Result<(), String> {
        let Self { name, child, builder, .. } = self;
        // Ends the stream, then drops the pipe so tar sees its end.
        let ended = builder.into_inner().map(drop);
        let output = child.wait_with_output().map_err(|error| error.to_string())?;
        if output.status.success() && ended.is_ok() {
            return Ok(());
        }
        // A full disk quota prints one line per message; the first says enough.
        let reason = String::from_utf8_lossy(&output.stderr).lines().next().unwrap_or("tar stopped").to_string();
        Err(format!("The mail of {name} could not be written: {reason}"))
    }
}

/// Adds the package's mail to the mailboxes. A message that is there already
/// is left alone, so unpacking the same mailbox again adds only what is new.
fn unpack(archive: &Path, places: &[Place], as_owner: AsOwner) -> Result<usize, String> {
    let unreadable = |error: std::io::Error| format!("Unreadable mail package: {error}");
    let mut package = tar::Archive::new(GzDecoder::new(File::open(archive).map_err(unreadable)?));
    let mut writer: Option<Writer> = None;
    let mut messages = 0;
    for entry in package.entries().map_err(unreadable)? {
        let mut entry = entry.map_err(unreadable)?;
        let full = String::from_utf8_lossy(&entry.path_bytes()).into_owned();
        if full == MANIFEST {
            continue;
        }
        let (name, path) = full
            .strip_prefix("mail/")
            .and_then(|rest| rest.split_once('/'))
            .ok_or_else(|| format!("Refusing {full} in the mail package."))?;
        let path = path.trim_end_matches('/');
        let kind = entry.header().entry_type();
        let item = if kind.is_file() || kind.is_dir() { classify(path, kind.is_dir()) } else { None }
            .ok_or_else(|| format!("Refusing {full} in the mail package."))?;
        // A mailbox the panel did not make here.
        let Some(place) = places.iter().find(|place| place.name == name) else {
            continue;
        };
        if writer.as_ref().is_none_or(|writer| writer.name != name) {
            if let Some(done) = writer.take() {
                done.close()?;
            }
            writer = Some(Writer::open(place, as_owner)?);
        }
        let Some(open) = writer.as_mut() else { continue };
        let message = matches!(item, Item::Message(..));
        let is_new = if message { open.messages.insert(item) } else { open.paths.insert(path.to_string()) };
        if !is_new {
            continue;
        }
        let mut header = clean_header(&entry);
        if open.builder.append_data(&mut header, path, &mut entry).is_err() {
            // Either the package broke off or tar did; tar's own words say which.
            let Some(broken) = writer.take() else { break };
            let name = broken.name.clone();
            broken.close()?;
            return Err(format!("The mail package ends in the middle of {name}."));
        }
        messages += usize::from(message);
    }
    if let Some(done) = writer.take() {
        done.close()?;
    }
    Ok(messages)
}

/// Readable by the panel, which owns the folder it asked for, and no one else.
fn share_with_panel(archive: &Path) {
    if let Some(owner) = archive
        .parent()
        .and_then(|parent| std::fs::metadata(parent).ok())
        .and_then(|meta| platform::files().owner(&meta).ok())
    {
        let _ = platform::files().set_owner(archive, &owner);
    }
    let _ = platform::files().set_mode(archive, FileMode::SiteFile);
}

// The tests run GNU find and tar, as a mail server does.
#[cfg(all(test, target_os = "linux"))]
mod tests {
    use super::*;
    use std::fs;

    fn same_user(_: &Place, program: &str) -> Result<Command, String> {
        Ok(Command::new(program))
    }

    fn write(root: &Path, path: &str, contents: &str) {
        let path = root.join(path);
        fs::create_dir_all(path.parent().unwrap()).unwrap();
        fs::write(path, contents).unwrap();
    }

    fn read(root: &Path, path: &str) -> String {
        fs::read_to_string(root.join(path)).unwrap()
    }

    fn place(root: &Path, name: &str) -> Place {
        let home = root.join(name).join("Maildir");
        fs::create_dir_all(&home).unwrap();
        Place { name: name.into(), mail_home: home.display().to_string(), site_owner: "bob".into() }
    }

    fn filled(root: &Path) -> Place {
        let info = place(root, "info");
        let home = Path::new(&info.mail_home);
        write(home, "cur/1.a.host,S=5:2,S", "first");
        write(home, "new/2.b.host", "second");
        fs::create_dir_all(home.join(".Sent/cur")).unwrap();
        fs::hard_link(home.join("new/2.b.host"), home.join(".Sent/cur/3.c.host:2,S")).unwrap();
        write(home, "dovecot-uidlist", "3 V1 N3");
        write(home, "dovecot.index.cache", "index");
        write(home, "tmp/9.partial", "half");
        write(home, ".dovecot.sieve", "discard;");
        for folder in [".Empty/cur", ".Empty/new", ".Empty/tmp"] {
            fs::create_dir_all(home.join(folder)).unwrap();
        }
        info
    }

    #[test]
    fn mail_moves_with_its_folders_flags_uids_and_times() {
        let (old, new, scratch) = (tempfile::tempdir().unwrap(), tempfile::tempdir().unwrap(), tempfile::tempdir().unwrap());
        let source = filled(old.path());
        let arrived = std::time::UNIX_EPOCH + std::time::Duration::from_secs(1_600_000_000);
        File::open(Path::new(&source.mail_home).join("new/2.b.host")).unwrap().set_modified(arrived).unwrap();
        let empty = place(old.path(), "empty");
        let archive = scratch.path().join("package.tar.gz");
        let manifest = serde_json::json!({"domain": "shop.test"});

        assert_eq!(pack(&archive, &manifest, &[source, empty], &same_user).unwrap(), (3, 0));
        assert_eq!(read_manifest(&archive).unwrap(), manifest);

        let target = place(new.path(), "info");
        assert_eq!(unpack(&archive, &[target.clone()], &same_user).unwrap(), 3);
        let home = Path::new(&target.mail_home);
        assert_eq!(read(home, "cur/1.a.host,S=5:2,S"), "first");
        assert_eq!(read(home, ".Sent/cur/3.c.host:2,S"), "second");
        assert_eq!(read(home, "dovecot-uidlist"), "3 V1 N3");
        assert_eq!(fs::metadata(home.join("new/2.b.host")).unwrap().modified().unwrap(), arrived);
        assert!(home.join(".Empty/new").is_dir());
        for left_out in ["dovecot.index.cache", "tmp/9.partial", ".dovecot.sieve"] {
            assert!(!home.join(left_out).exists(), "{left_out}");
        }
    }

    #[test]
    fn unpacking_again_adds_only_new_mail_and_keeps_what_changed_here() {
        let (old, new, scratch) = (tempfile::tempdir().unwrap(), tempfile::tempdir().unwrap(), tempfile::tempdir().unwrap());
        let source = filled(old.path());
        let target = place(new.path(), "info");
        let archive = scratch.path().join("package.tar.gz");
        pack(&archive, &serde_json::json!({}), &[source.clone()], &same_user).unwrap();
        unpack(&archive, &[target.clone()], &same_user).unwrap();

        // Read on the new server, and new mail on both.
        let home = Path::new(&target.mail_home);
        fs::rename(home.join("new/2.b.host"), home.join("cur/2.b.host:2,S")).unwrap();
        write(home, "new/7.here.host", "here");
        write(home, "dovecot-uidlist", "3 V1 N9");
        write(Path::new(&source.mail_home), "new/8.late.host", "late");

        pack(&archive, &serde_json::json!({}), &[source], &same_user).unwrap();
        assert_eq!(unpack(&archive, &[target.clone()], &same_user).unwrap(), 1);
        assert_eq!(read(home, "new/8.late.host"), "late");
        assert_eq!(read(home, "new/7.here.host"), "here");
        assert_eq!(read(home, "dovecot-uidlist"), "3 V1 N9");
        assert!(!home.join("new/2.b.host").exists(), "a message is not there twice");
    }

    #[test]
    fn links_in_a_maildir_are_not_followed_into_the_package() {
        let (old, scratch) = (tempfile::tempdir().unwrap(), tempfile::tempdir().unwrap());
        let source = filled(old.path());
        write(scratch.path(), "outside/cur/secret", "secret");
        let home = Path::new(&source.mail_home);
        std::os::unix::fs::symlink(scratch.path().join("outside/cur/secret"), home.join("cur/link")).unwrap();
        std::os::unix::fs::symlink(scratch.path().join("outside"), home.join(".Linked")).unwrap();
        let archive = scratch.path().join("package.tar.gz");

        assert_eq!(pack(&archive, &serde_json::json!({}), &[source], &same_user).unwrap(), (3, 0));
    }

    #[test]
    fn a_package_with_anything_but_mail_is_refused() {
        let (new, scratch) = (tempfile::tempdir().unwrap(), tempfile::tempdir().unwrap());
        let target = place(new.path(), "info");
        for (name, kind) in [
            ("mail/info/.dovecot.sieve", tar::EntryType::Regular),
            ("mail/info/cur/link", tar::EntryType::Symlink),
            ("mail/info/notes.txt", tar::EntryType::Regular),
            ("etc/passwd", tar::EntryType::Regular),
            ("mail/info/cur/../../../../x", tar::EntryType::Regular),
        ] {
            let archive = scratch.path().join("bad.tar.gz");
            let mut builder = tar::Builder::new(GzEncoder::new(File::create(&archive).unwrap(), Compression::fast()));
            let mut header = tar::Header::new_gnu();
            // Written by hand: the builder refuses `..` itself.
            header.as_mut_bytes()[..name.len()].copy_from_slice(name.as_bytes());
            header.set_entry_type(kind);
            header.set_size(0);
            header.set_mode(0o600);
            header.set_cksum();
            builder.append(&header, std::io::empty()).unwrap();
            builder.into_inner().unwrap().finish().unwrap();

            assert!(unpack(&archive, &[target.clone()], &same_user).is_err(), "{name}");
        }
    }

    #[test]
    fn a_cut_off_package_is_an_error() {
        let (old, new, scratch) = (tempfile::tempdir().unwrap(), tempfile::tempdir().unwrap(), tempfile::tempdir().unwrap());
        let source = filled(old.path());
        let archive = scratch.path().join("package.tar.gz");
        pack(&archive, &serde_json::json!({}), &[source], &same_user).unwrap();
        let bytes = fs::read(&archive).unwrap();
        fs::write(&archive, &bytes[..bytes.len() / 2]).unwrap();

        assert!(unpack(&archive, &[place(new.path(), "info")], &same_user).is_err());
    }

    #[test]
    fn the_package_stays_in_migration_storage() {
        let storage = tempfile::tempdir().unwrap();
        let root = storage.path().join("migrations");
        fs::create_dir_all(root.join("one")).unwrap();
        let inside = |path: &str| archive_path(&root, &root.join(path).display().to_string());

        assert!(inside("one/package.tar.gz").is_ok());
        assert!(inside("one/package.zip").is_err());
        assert!(inside("../package.tar.gz").is_err());
        assert!(inside("missing/package.tar.gz").is_err());
        assert!(!valid_name("../x") && !valid_name("..") && !valid_name("a/b") && valid_name("first.last+x"));
    }
}
