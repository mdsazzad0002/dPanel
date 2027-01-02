import { createHash } from 'node:crypto';
import { mkdirSync, readdirSync, readFileSync, statSync, writeFileSync, existsSync } from 'node:fs';
import { join, relative, resolve, sep } from 'node:path';
import { deflateRawSync } from 'node:zlib';

const root = resolve(process.argv[2] || process.cwd());
const manifestPath = join(root, 'theme.json');

if (!existsSync(manifestPath)) {
    console.error('Error: theme.json not found in project root.');
    process.exit(1);
}

const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
for (const key of ['id', 'name', 'version', 'api', 'entry']) {
    if (!manifest[key]) {
        console.error(`Error: theme.json is missing required field "${key}".`);
        process.exit(1);
    }
}
if (!/^[a-z0-9][a-z0-9-]{1,62}$/.test(manifest.id) || manifest.id === 'default') {
    console.error(`Error: invalid or reserved theme id "${manifest.id}".`);
    process.exit(1);
}
if (manifest.api !== 1) {
    console.error(`Error: unsupported theme api "${manifest.api}" (expected 1).`);
    process.exit(1);
}

const ALLOWED_EXT = new Set([
    'json', 'css', 'js', 'mjs', 'map',
    'png', 'jpg', 'jpeg', 'webp', 'gif', 'avif', 'svg', 'ico',
    'woff', 'woff2', 'ttf', 'otf', 'txt', 'md',
]);
const ALLOWED_NO_EXT = new Set(['license', 'readme', 'notice', 'changelog']);
const BLOCKED_SEGMENTS = new Set([
    'php', 'phtml', 'phar', 'sh', 'bash', 'py', 'pl', 'rb', 'cgi', 'exe', 'htaccess', 'htpasswd',
]);

const entries = [];

const addFile = (absPath, zipRel) => {
    const cleanRel = zipRel.split(sep).join('/');
    const base = cleanRel.split('/').pop().toLowerCase();
    if (cleanRel.split('/').some((seg) => seg.startsWith('.'))) {
        throw new Error(`Refusing hidden/dotfile in package: ${cleanRel}`);
    }
    if (base.includes('.')) {
        const parts = base.split('.');
        const ext = parts.pop();
        for (const seg of parts.slice(1)) {
            if (BLOCKED_SEGMENTS.has(seg) || /^php\d*$/.test(seg)) {
                throw new Error(`Refusing blocked filename segment in package: ${cleanRel}`);
            }
        }
        if (BLOCKED_SEGMENTS.has(ext) || /^php\d*$/.test(ext) || !ALLOWED_EXT.has(ext)) {
            throw new Error(`Refusing unsupported extension in package: ${cleanRel}`);
        }
    } else if (!ALLOWED_NO_EXT.has(base)) {
        throw new Error(`Refusing extensionless file in package: ${cleanRel}`);
    }
    entries.push({ name: cleanRel, data: readFileSync(absPath) });
};

const walk = (dir) => {
    for (const item of readdirSync(dir)) {
        const abs = join(dir, item);
        const st = statSync(abs);
        if (st.isDirectory()) {
            walk(abs);
        } else if (st.isFile()) {
            addFile(abs, relative(root, abs));
        }
    }
};

addFile(manifestPath, 'theme.json');

const distDir = join(root, 'dist');
if (!existsSync(distDir)) {
    console.error('Error: dist/ directory not found. Run "npm run build" first.');
    process.exit(1);
}
walk(distDir);

for (const optional of [manifest.screenshot, 'README.md', 'LICENSE'].filter(Boolean)) {
    const abs = join(root, optional);
    const rel = optional.replace(/^\/+/, '');
    if (existsSync(abs) && !entries.some((e) => e.name === rel)) {
        addFile(abs, rel);
    }
}

for (const required of [manifest.entry?.css, manifest.entry?.js].filter(Boolean)) {
    const rel = required.replace(/^\/+/, '');
    if (!entries.some((e) => e.name === rel)) {
        console.error(`Error: declared entry "${rel}" was not found after build.`);
        process.exit(1);
    }
}

// Pure-Node PKZIP builder (DEFLATE, zero external dependencies — works on Linux/macOS/Windows/Termux).
const crcTable = new Uint32Array(256);
for (let i = 0; i < 256; i++) {
    let c = i;
    for (let k = 0; k < 8; k++) c = (c & 1) ? (0xedb88320 ^ (c >>> 1)) : (c >>> 1);
    crcTable[i] = c >>> 0;
}
const crc32 = (buf) => {
    let crc = 0xffffffff;
    for (let i = 0; i < buf.length; i++) crc = crcTable[(crc ^ buf[i]) & 0xff] ^ (crc >>> 8);
    return (crc ^ 0xffffffff) >>> 0;
};

const buildZip = (files) => {
    const localParts = [];
    const centralParts = [];
    let offset = 0;

    for (const file of files) {
        const nameBuf = Buffer.from(file.name, 'utf8');
        const raw = file.data;
        const compressed = deflateRawSync(raw, { level: 6 });
        const useDeflate = compressed.length < raw.length;
        const body = useDeflate ? compressed : raw;
        const method = useDeflate ? 8 : 0;
        const crc = crc32(raw);

        const local = Buffer.alloc(30);
        local.writeUInt32LE(0x04034b50, 0);
        local.writeUInt16LE(20, 4);
        local.writeUInt16LE(0x0800, 6); // UTF-8 filename flag
        local.writeUInt16LE(method, 8);
        local.writeUInt16LE(0, 10);
        local.writeUInt16LE(0, 12);
        local.writeUInt32LE(crc, 14);
        local.writeUInt32LE(body.length, 18);
        local.writeUInt32LE(raw.length, 22);
        local.writeUInt16LE(nameBuf.length, 26);
        local.writeUInt16LE(0, 28);

        localParts.push(local, nameBuf, body);

        const central = Buffer.alloc(46);
        central.writeUInt32LE(0x02014b50, 0);
        central.writeUInt16LE(20, 4);
        central.writeUInt16LE(20, 6);
        central.writeUInt16LE(0x0800, 8);
        central.writeUInt16LE(method, 10);
        central.writeUInt16LE(0, 12);
        central.writeUInt16LE(0, 14);
        central.writeUInt32LE(crc, 16);
        central.writeUInt32LE(body.length, 20);
        central.writeUInt32LE(raw.length, 24);
        central.writeUInt16LE(nameBuf.length, 28);
        central.writeUInt16LE(0, 30);
        central.writeUInt16LE(0, 32);
        central.writeUInt16LE(0, 34);
        central.writeUInt16LE(0, 36);
        central.writeUInt32LE(0, 38);
        central.writeUInt32LE(offset, 42);

        centralParts.push(central, nameBuf);
        offset += local.length + nameBuf.length + body.length;
    }

    const centralDir = Buffer.concat(centralParts);
    const eocd = Buffer.alloc(22);
    eocd.writeUInt32LE(0x06054b50, 0);
    eocd.writeUInt16LE(0, 4);
    eocd.writeUInt16LE(0, 6);
    eocd.writeUInt16LE(files.length, 8);
    eocd.writeUInt16LE(files.length, 10);
    eocd.writeUInt32LE(centralDir.length, 12);
    eocd.writeUInt32LE(offset, 16);
    eocd.writeUInt16LE(0, 20);

    return Buffer.concat([...localParts, centralDir, eocd]);
};

const releaseDir = join(root, 'release');
mkdirSync(releaseDir, { recursive: true });
const outFile = join(releaseDir, `${manifest.id}-${manifest.version}.zip`);
const zipBuffer = buildZip(entries);
writeFileSync(outFile, zipBuffer);

const sha256 = createHash('sha256').update(zipBuffer).digest('hex');
console.log(`Packed ${entries.length} files -> ${relative(root, outFile)} (${(zipBuffer.length / 1024).toFixed(1)} KB)`);
console.log(`SHA-256: ${sha256}`);
console.log(`Release tag preview: ${manifest.version}-${sha256.slice(0, 8)}`);
