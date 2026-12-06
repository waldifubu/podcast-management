// TeraBox service of the podcast app: stores media files at TeraBox and delivers them with HTTP range support.
//
// Setup:  node terabox-api.js init   (creates .env.terabox.local, then fill in TERABOX_NDUS)
// Start:  pnpm terabox               (reads .env.terabox.local)
// Listens on 127.0.0.1 only. Only /t/... is reachable from outside, through nginx on the same server.
//
// GET / prints the endpoint list below as plain text.
//
// Log: every request, upload, download from TeraBox and delete, as one line on the console and in
// var/log/terabox.log (TERABOX_LOG_FILE, empty = console only).
//
// Signature for /t/: sig = hex(HMAC-SHA256(TERABOX_SIGNING_KEY, "<storageKey>\n<exp>")), exp = Unix seconds.
// Create a test link: node terabox-api.js sign <storageKey>

import crypto from 'node:crypto';
import fs from 'node:fs';
import fsp from 'node:fs/promises';
import path from 'node:path';
import { pipeline } from 'node:stream/promises';
import express from 'express';
import { TeraBoxApp } from 'terabox-api';
import { getChunkSize, hashFile } from 'terabox-api/helper.js';

const ENDPOINTS = `Welcome to the TeraBox service of the podcast app. It stores media files at TeraBox and delivers them with HTTP range support.

  Endpoints
  GET    /                         -          This list
  GET    /health                   API key    Check the TeraBox login
  PUT    /files/<storageKey>       API key    Upload a file (body = raw bytes, header X-Checksum-Sha256)
  DELETE /files/<storageKey>       API key    Delete a file (missing file = 204)
  GET    /files/<storageKey>       API key    Deliver a file (Range)
  GET    /t/<storageKey>?exp&sig   Signature  Deliver a file (Range), target of the 302 from /media/UUID.ext
  GET    /debug/probe/<storageKey> API key    Test the TeraBox download link: cookie, user agent, range, age

API key: header "Authorization: Bearer <TERABOX_API_KEY>"
`;

const config = {
    host: '127.0.0.1',
    port: Number(process.env.TERABOX_PORT ?? 3100),
    ndus: process.env.TERABOX_NDUS ?? '',
    apiKey: process.env.TERABOX_API_KEY ?? '',
    signingKey: process.env.TERABOX_SIGNING_KEY ?? '',
    publicBaseUrl: (process.env.TERABOX_PUBLIC_BASE_URL ?? 'http://127.0.0.1:3100').replace(/\/$/, ''),
    remoteRoot: (process.env.TERABOX_REMOTE_ROOT ?? '/podcast').replace(/\/$/, ''),
    cacheDir: path.resolve(process.env.TERABOX_CACHE_DIR ?? 'var/terabox/cache'),
    tmpDir: path.resolve(process.env.TERABOX_TMP_DIR ?? 'var/terabox/tmp'),
    logFile: process.env.TERABOX_LOG_FILE === '' ? null : path.resolve(process.env.TERABOX_LOG_FILE ?? 'var/log/terabox.log'),
    maxUploadBytes: Number(process.env.TERABOX_MAX_UPLOAD_BYTES ?? 1024 ** 3),
    dlinkTtlMs: 30 * 60 * 1000,
};

// A podcast app as it would fetch the file: no cookie, its own user agent (only used by /debug/probe).
const PODCAST_UA = 'AppleCoreMedia/1.0.0.21E236 (iPhone; U; CPU OS 17_4 like Mac OS X; en_us)';

const MIME_TYPES = {
    mp3: 'audio/mpeg', m4a: 'audio/mp4', aac: 'audio/aac', ogg: 'audio/ogg', opus: 'audio/ogg', wav: 'audio/wav',
    jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp',
};

// ---------------------------------------------------------------------------------------------------------------
// TeraBox

const tb = new TeraBoxApp(config.ndus);
tb.TERABOX_TIMEOUT = 60000; // The default of 10 s is too short for 4 MiB chunks on a slow uplink.

let loginState = { ok: false, checkedAt: 0, error: 'not checked yet' };

async function ensureLogin(force = false) {
    if (!force && loginState.ok && Date.now() - loginState.checkedAt < 10 * 60 * 1000) {
        return;
    }
    try {
        const check = await tb.checkLogin();
        if (check.errno !== 0) {
            throw new Error(`checkLogin errno ${check.errno}: cookie expired or wrong`);
        }
        await tb.updateAppData();
        loginState = { ok: true, checkedAt: Date.now(), error: null };
    } catch (error) {
        loginState = { ok: false, checkedAt: Date.now(), error: describeError(error) };
        throw httpError(503, `TeraBox not reachable: ${loginState.error}`);
    }
}

// TeraBoxApp keeps the cookie and tokens in the instance: run calls one after another.
let queue = Promise.resolve();
function serial(task) {
    const run = queue.then(task, task);
    queue = run.catch(() => {});
    return run;
}

const remotePath = (key) => `${config.remoteRoot}/${key}`;

async function getRemoteMeta(key) {
    const res = await tb.getFileMeta([remotePath(key)]);
    const info = Array.isArray(res.info) ? res.info[0] : null;
    if (res.errno !== 0 || !info || info.errno || !info.fs_id) {
        return null;
    }
    return info;
}

async function uploadToTerabox(localFile, key, size) {
    const hash = await quietly(() => hashFile(localFile));
    const dir = path.posix.dirname(remotePath(key));
    const data = {
        remote_dir: dir,
        file: path.posix.basename(key),
        size,
        hash,
        uploaded: new Array(hash.chunks.length).fill(false),
    };

    await tb.createDir(dir); // If the folder exists already, this only returns an errno.

    const pre = await tb.precreateFile(data);
    if (pre.errno !== 0) {
        throw new Error(`precreate errno ${pre.errno}`);
    }
    data.upload_id = pre.uploadid;

    if (pre.return_type !== 2) { // 2 = TeraBox knew the file already (rapid upload)
        await tb.getUploadHost();
        const handle = await fsp.open(localFile, 'r');
        try {
            const chunkSize = getChunkSize(size); // the same size that hashFile used for the chunk hashes
            for (let part = 0; part < hash.chunks.length; part++) {
                const start = part * chunkSize;
                const length = Math.min(chunkSize, size - start);
                const buffer = Buffer.alloc(length);
                await handle.read(buffer, 0, length, start);
                await withRetries(5, async () => {
                    const res = await tb.uploadChunk(data, part, new Blob([buffer]));
                    if (res.md5 !== hash.chunks[part]) {
                        throw new Error(`MD5 of part ${part + 1} does not match`);
                    }
                });
            }
        } finally {
            await handle.close();
        }
    }

    const created = await tb.createFile(data);
    if (created.errno !== 0) {
        throw new Error(`create errno ${created.errno}`);
    }
    return { path: created.path, fs_id: created.fs_id, size, rapid: pre.return_type === 2 };
}

// Download links are only valid for a while and need the cookie: keep them briefly, fetch a new one on failure.
const dlinkCache = new Map();

async function getDlink(key, { fresh = false } = {}) {
    const cached = dlinkCache.get(key);
    if (!fresh && cached && Date.now() - cached.at < config.dlinkTtlMs) {
        return cached;
    }
    const meta = await serial(() => getRemoteMeta(key));
    if (!meta) {
        return null;
    }
    const res = await serial(() => tb.download([meta.fs_id]));
    const entry = Array.isArray(res.dlink) ? res.dlink.find((d) => String(d.fs_id) === String(meta.fs_id)) : null;
    if (res.errno !== 0 || !entry?.dlink) {
        throw httpError(502, `TeraBox returned no download link (errno ${res.errno})`);
    }
    const value = { url: entry.dlink, at: Date.now(), size: Number(meta.size) };
    dlinkCache.set(key, value);
    return value;
}

// Follows redirects itself, so that the cookie and user agent reach the storage server.
async function fetchUpstream(url, { range, method = 'GET', cookie = true, ua = tb.params.ua, signal } = {}) {
    let current = url;
    const hops = [];
    for (let i = 0; i < 5; i++) {
        const headers = { 'User-Agent': ua };
        if (cookie) headers.Cookie = tb.params.cookie;
        if (range) headers.Range = range;
        const res = await fetch(current, { method, headers, redirect: 'manual', signal });
        hops.push({ host: new URL(current).host, status: res.status });
        const location = res.headers.get('location');
        if (res.status >= 300 && res.status < 400 && location) {
            await res.body?.cancel();
            current = new URL(location, current).href;
            continue;
        }
        return { res, hops };
    }
    throw httpError(502, 'Too many redirects at TeraBox');
}

// ---------------------------------------------------------------------------------------------------------------
// Disk cache. Filled on upload and on the first request; after that it serves ranges from disk.

const cachePath = (key) => path.join(config.cacheDir, ...key.split('/'));
const filling = new Map();

function fillCache(key) {
    if (filling.has(key)) {
        return filling.get(key);
    }
    const job = (async () => {
        const target = cachePath(key);
        const tmp = path.join(config.tmpDir, `fill-${crypto.randomUUID()}`);
        try {
            const link = await getDlink(key);
            if (!link) return;
            const started = Date.now();
            log('terabox-download', 'start', { file: key, source: remotePath(key), target, size: formatBytes(link.size) });
            let { res } = await fetchUpstream(link.url);
            if (res.status === 403 || res.status === 404) {
                await res.body?.cancel();
                ({ res } = await fetchUpstream((await getDlink(key, { fresh: true })).url));
            }
            if (res.status !== 200) {
                await res.body?.cancel();
                throw new Error(`TeraBox answered ${res.status}`);
            }
            await pipeline(res.body, fs.createWriteStream(tmp));
            const { size } = await fsp.stat(tmp);
            if (size !== link.size) {
                throw new Error(`size ${size} instead of ${link.size}`);
            }
            await fsp.mkdir(path.dirname(target), { recursive: true });
            await fsp.rename(tmp, target);
            const seconds = (Date.now() - started) / 1000;
            log('terabox-download', 'done', {
                file: key, target, size: formatBytes(size),
                duration: `${seconds.toFixed(1)}s`, speed: `${((size * 8) / 1e6 / seconds).toFixed(2)}Mbit/s`,
            });
        } catch (error) {
            log('terabox-download', 'failed', { file: key, error: describeError(error) });
            await fsp.rm(tmp, { force: true });
        } finally {
            filling.delete(key);
        }
    })();
    filling.set(key, job);
    return job;
}

// ---------------------------------------------------------------------------------------------------------------
// Delivery

async function serveFile(req, res, key) {
    const type = MIME_TYPES[path.extname(key).slice(1).toLowerCase()] ?? 'application/octet-stream';
    const local = cachePath(key);

    if (fs.existsSync(local)) {
        // sendFile handles Range (206/416), ETag and Last-Modified.
        return res.sendFile(local, {
            headers: { 'Content-Type': type, 'X-Content-Type-Options': 'nosniff', 'X-Cache': 'HIT' },
            maxAge: '1d',
            dotfiles: 'allow',
        });
    }

    // Not cached: pass this request through from TeraBox and fill the cache in the background.
    await serial(() => ensureLogin());
    let link = await getDlink(key);
    if (!link) {
        throw httpError(404, 'File does not exist');
    }
    void fillCache(key);

    const range = typeof req.headers.range === 'string' && /^bytes=\d*-\d*$/.test(req.headers.range) ? req.headers.range : undefined;
    const abort = new AbortController();
    res.on('close', () => abort.abort());

    let { res: up } = await fetchUpstream(link.url, { range, method: req.method, signal: abort.signal });
    if (up.status === 403 || up.status === 404) {
        await up.body?.cancel();
        link = await getDlink(key, { fresh: true });
        ({ res: up } = await fetchUpstream(link.url, { range, method: req.method, signal: abort.signal }));
    }
    if (![200, 206, 416].includes(up.status)) {
        await up.body?.cancel();
        throw httpError(502, `TeraBox answered ${up.status}`);
    }

    res.status(up.status);
    res.set({ 'Content-Type': type, 'Accept-Ranges': 'bytes', 'X-Content-Type-Options': 'nosniff', 'X-Cache': 'MISS' });
    for (const name of ['content-length', 'content-range']) {
        const value = up.headers.get(name);
        if (value) res.set(name, value);
    }
    if (!up.body || req.method === 'HEAD') {
        return res.end();
    }
    try {
        await pipeline(up.body, res);
    } catch (error) {
        if (!abort.signal.aborted) throw error;
    }
}

// ---------------------------------------------------------------------------------------------------------------
// HTTP

const app = express();
app.disable('x-powered-by');
app.set('trust proxy', 'loopback'); // nginx on the same server: trust X-Forwarded-For from there only

// Only requests via 127.0.0.1 (directly or through nginx). listen() binds there anyway.
app.use((req, res, next) => {
    const ip = req.socket.remoteAddress ?? '';
    if (ip === '127.0.0.1' || ip === '::1' || ip === '::ffff:127.0.0.1') return next();
    res.status(403).end();
});

// One line per request, once the response is finished or aborted. The signature in the query string is not logged.
app.use((req, res, next) => {
    const started = Date.now();
    res.on('close', () => {
        const length = Number(res.get('content-length'));
        log('request', `${req.method} ${req.path}`, {
            status: res.statusCode,
            range: req.get('range'),
            length: Number.isFinite(length) ? formatBytes(length) : undefined, // Content-Length; with aborted=true less arrived
            response: res.get('content-range'),
            cache: res.get('x-cache'),
            aborted: res.writableFinished ? undefined : true,
            duration: `${Date.now() - started}ms`,
            ip: req.ip,
            ua: req.get('user-agent'),
        });
    });
    next();
});

const requireApiKey = (req, res, next) => {
    const given = Buffer.from((req.get('authorization') ?? '').replace(/^Bearer /, ''));
    const expected = Buffer.from(config.apiKey);
    if (config.apiKey.length >= 32 && given.length === expected.length && crypto.timingSafeEqual(given, expected)) {
        return next();
    }
    res.status(401).json({ error: 'API key missing or wrong' });
};

const requireSignature = (req, res, next) => {
    const key = storageKey(req);
    const exp = Number(req.query.exp);
    const given = Buffer.from(String(req.query.sig ?? ''), 'hex');
    const expected = crypto.createHmac('sha256', config.signingKey).update(`${key}\n${exp}`).digest();
    if (config.signingKey.length >= 32 && Number.isSafeInteger(exp) && exp * 1000 > Date.now()
        && given.length === expected.length && crypto.timingSafeEqual(given, expected)) {
        return next();
    }
    res.status(403).json({ error: 'Signature missing, wrong or expired' });
};

function storageKey(req) {
    const key = [].concat(req.params.key ?? []).join('/');
    if (key.length > 1024 || !/^[A-Za-z0-9._-]+(\/[A-Za-z0-9._-]+)*$/.test(key) || key.split('/').some((s) => s === '.' || s === '..')) {
        throw httpError(400, 'Invalid storageKey');
    }
    return key;
}

const route = (fn) => (req, res, next) => fn(req, res).catch(next);

app.get('/', (req, res) => {
    res.type('text/plain; charset=utf-8').send(ENDPOINTS);
});

app.get('/health', requireApiKey, route(async (req, res) => {
    await serial(() => ensureLogin(true));
    res.json({ ok: true, account: tb.params.account_id, vip: tb.params.is_vip, host: tb.params.whost });
}));

app.put('/files/*key', requireApiKey, route(async (req, res) => {
    const key = storageKey(req);
    const expectedSha = String(req.get('x-checksum-sha256') ?? '').toLowerCase();
    if (!/^[0-9a-f]{64}$/.test(expectedSha)) {
        throw httpError(400, 'Header X-Checksum-Sha256 missing');
    }
    await serial(() => ensureLogin());
    if (await serial(() => getRemoteMeta(key))) {
        throw httpError(409, 'File exists already');
    }

    await fsp.mkdir(config.tmpDir, { recursive: true });
    const tmp = path.join(config.tmpDir, `upload-${crypto.randomUUID()}`);
    try {
        const sha = crypto.createHash('sha256');
        let size = 0;
        req.on('data', (chunk) => {
            size += chunk.length;
            sha.update(chunk);
            if (size > config.maxUploadBytes) req.destroy(httpError(413, 'File too large'));
        });
        await pipeline(req, fs.createWriteStream(tmp));
        if (sha.digest('hex') !== expectedSha) {
            throw httpError(422, 'Checksum does not match');
        }

        const started = Date.now();
        log('upload', 'start', { file: key, target: remotePath(key), size: formatBytes(size) });
        let result;
        try {
            result = await serial(() => uploadToTerabox(tmp, key, size));
        } catch (error) {
            log('upload', 'failed', { file: key, target: remotePath(key), error: describeError(error) });
            throw error;
        }
        const seconds = (Date.now() - started) / 1000;
        log('upload', 'done', {
            file: key, target: result.path, size: formatBytes(size), fs_id: result.fs_id,
            duration: `${seconds.toFixed(1)}s`, speed: `${((size * 8) / 1e6 / seconds).toFixed(2)}Mbit/s`, rapid: result.rapid,
        });

        // New episodes are requested right away: keep the file in the cache.
        await fsp.mkdir(path.dirname(cachePath(key)), { recursive: true });
        await fsp.rename(tmp, cachePath(key));

        res.status(201).json({ ...result, seconds, mbitPerSecond: +((size * 8) / 1e6 / seconds).toFixed(2) });
    } finally {
        await fsp.rm(tmp, { force: true });
    }
}));

app.delete('/files/*key', requireApiKey, route(async (req, res) => {
    const key = storageKey(req);
    await serial(() => ensureLogin());
    if (await serial(() => getRemoteMeta(key))) {
        const result = await serial(() => tb.filemanager('delete', [remotePath(key)]));
        if (result.errno !== 0) {
            log('delete', 'failed', { file: key, target: remotePath(key), errno: result.errno });
            throw httpError(502, `Delete failed (errno ${result.errno})`);
        }
        log('delete', 'done', { file: key, target: remotePath(key) });
    } else {
        log('delete', 'not found', { file: key, target: remotePath(key) });
    }
    dlinkCache.delete(key);
    await fsp.rm(cachePath(key), { force: true });
    res.status(204).end();
}));

const serve = route(async (req, res) => {
    await serveFile(req, res, storageKey(req));
});
app.get('/files/*key', requireApiKey, serve);
app.get('/t/*key', requireSignature, serve);

// Tests the download link: does a podcast app get the file without the cookie? Does Range work? How old may a link be?
// The first link per file is kept in var/terabox/probe-links.json, so that it can be checked again hours later.
app.get('/debug/probe/*key', requireApiKey, route(async (req, res) => {
    const key = storageKey(req);
    await serial(() => ensureLogin());
    const storeFile = path.join(path.dirname(config.cacheDir), 'probe-links.json');
    const store = JSON.parse(await fsp.readFile(storeFile, 'utf8').catch(() => '{}'));

    const fresh = await getDlink(key, { fresh: true });
    if (!fresh) throw httpError(404, 'File does not exist');
    store[key] ??= { url: fresh.url, at: fresh.at };
    await fsp.writeFile(storeFile, JSON.stringify(store, null, 2));

    const size = fresh.size;
    const mid = Math.floor(size / 2);
    const cases = {
        podcastApp_noCookie: { cookie: false, ua: PODCAST_UA, range: 'bytes=0-1023' },
        server_cookie_rangeStart: { range: 'bytes=0-1023' },
        server_cookie_rangeMiddle: { range: `bytes=${mid}-${mid + 1023}` },
        server_cookie_rangeEnd: { range: 'bytes=-1024' },
        server_cookie_otherUserAgent: { ua: PODCAST_UA, range: 'bytes=0-1023' },
        server_cookie_head: { method: 'HEAD' },
    };
    const probe = async (url, opts) => {
        try {
            const { res: up, hops } = await fetchUpstream(url, { ...opts, signal: AbortSignal.timeout(30000) });
            await up.body?.cancel();
            return { status: up.status, contentRange: up.headers.get('content-range'), contentLength: up.headers.get('content-length'), acceptRanges: up.headers.get('accept-ranges'), hops };
        } catch (error) {
            return { error: describeError(error) };
        }
    };

    const result = { key, size, newLink: {}, firstLink: { ageMinutes: Math.round((Date.now() - store[key].at) / 60000) } };
    for (const [name, opts] of Object.entries(cases)) {
        result.newLink[name] = await probe(fresh.url, opts);
    }
    result.firstLink.server_cookie_rangeStart = await probe(store[key].url, cases.server_cookie_rangeStart);
    result.firstLink.podcastApp_noCookie = await probe(store[key].url, cases.podcastApp_noCookie);
    res.json(result);
}));

app.use((error, req, res, next) => {
    const status = error.status ?? 500;
    if (status >= 500) log('error', `${req.method} ${req.path}`, { status, error: describeError(error) });
    if (res.headersSent) return res.destroy();
    res.status(status).json({ error: status >= 500 && !error.status ? 'Internal error' : error.message });
});

// ---------------------------------------------------------------------------------------------------------------
// Helpers

let logStream = null;

function log(area, message, fields = {}) {
    const parts = Object.entries(fields)
        .filter(([, value]) => value !== undefined && value !== null && value !== '')
        .map(([name, value]) => `${name}=${/[\s"]/.test(String(value)) ? JSON.stringify(String(value)) : value}`);
    const line = `${new Date().toISOString()} [${area}] ${message}${parts.length ? ' ' + parts.join(' ') : ''}`;
    console.log(line);
    logStream?.write(line + '\n');
}

function formatBytes(bytes) {
    if (!Number.isFinite(bytes)) return undefined;
    const units = ['B', 'KiB', 'MiB', 'GiB'];
    let value = bytes;
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }
    return `${unit === 0 ? value : value.toFixed(1)}${units[unit]}(${bytes})`;
}

function httpError(status, message) {
    return Object.assign(new Error(message), { status });
}

function describeError(error) {
    const parts = [];
    for (let e = error; e && parts.length < 4; e = e.cause) parts.push(e.message ?? String(e));
    return parts.join(' <- ');
}

// hashFile writes progress bars to stdout; in a server they only clutter the log.
async function quietly(fn) {
    const write = process.stdout.write;
    process.stdout.write = () => true;
    try {
        return await fn();
    } finally {
        process.stdout.write = write;
    }
}

async function withRetries(times, fn) {
    for (let i = 1; ; i++) {
        try {
            return await fn();
        } catch (error) {
            if (i >= times) throw error;
            await new Promise((r) => setTimeout(r, 1000 * i));
        }
    }
}

function signUrl(key, ttlSeconds = 24 * 3600) {
    const exp = Math.floor(Date.now() / 1000) + ttlSeconds;
    const sig = crypto.createHmac('sha256', config.signingKey).update(`${key}\n${exp}`).digest('hex');
    return `${config.publicBaseUrl}/t/${key.split('/').map(encodeURIComponent).join('/')}?exp=${exp}&sig=${sig}`;
}

// ---------------------------------------------------------------------------------------------------------------
// Start

const [command, arg] = process.argv.slice(2);

if (command === 'sign') {
    if (!config.signingKey || !arg) {
        console.error('Usage: node terabox-api.js sign <storageKey>   (TERABOX_SIGNING_KEY must be set)');
        process.exit(1);
    }
    console.log(signUrl(arg));
} else if (command === 'init') {
    // Creates .env.terabox.local with new keys (ignored by git). An existing file is left alone.
    if (fs.existsSync('.env.terabox.local')) {
        console.error('.env.terabox.local exists already, nothing changed.');
        process.exit(1);
    }
    fs.writeFileSync('.env.terabox.local', [
        '# Value of the "ndus" cookie from a logged-in browser (terabox.com, developer tools > Application > Cookies)',
        'TERABOX_NDUS=',
        '# Symfony sends it as "Authorization: Bearer ..." (upload, delete, health)',
        `TERABOX_API_KEY=${crypto.randomBytes(32).toString('hex')}`,
        '# Signs the public links /t/... (Symfony needs the same value)',
        `TERABOX_SIGNING_KEY=${crypto.randomBytes(32).toString('hex')}`,
        'TERABOX_PORT=3100',
        '# Public address of nginx in front of the service (used by "sign")',
        'TERABOX_PUBLIC_BASE_URL=http://127.0.0.1:3100',
        'TERABOX_REMOTE_ROOT=/podcast',
        '',
    ].join('\n'), { mode: 0o600 });
    console.log('.env.terabox.local created. Now fill in TERABOX_NDUS.');
} else {
    const missing = ['TERABOX_NDUS', 'TERABOX_API_KEY', 'TERABOX_SIGNING_KEY'].filter((name) => !process.env[name]);
    if (missing.length) {
        console.error(`Missing: ${missing.join(', ')}. See .env.terabox.local (node terabox-api.js init creates it).`);
        process.exit(1);
    }
    await fsp.mkdir(config.cacheDir, { recursive: true });
    await fsp.mkdir(config.tmpDir, { recursive: true });
    if (config.logFile) {
        await fsp.mkdir(path.dirname(config.logFile), { recursive: true });
        logStream = fs.createWriteStream(config.logFile, { flags: 'a' });
    }
    app.listen(config.port, config.host, () => {
        log('start', `TeraBox service on http://${config.host}:${config.port}`, { log: config.logFile ?? 'console only' });
        serial(() => ensureLogin()).then(
            () => log('start', 'TeraBox login ok', { host: tb.params.whost }),
            (error) => log('start', 'TeraBox login failed', { error: error.message }),
        );
    });
}
