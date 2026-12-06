// Filen service of the podcast app: stores media files at Filen (filen.io) and delivers them with HTTP range support.
//
// Filen encrypts everything on the client (end-to-end), so the files at Filen are not readable by a podcast app.
// This service logs in with the official SDK (@filen/sdk, AGPL-3.0), encrypts on upload and decrypts on delivery.
//
// Setup:  node filen-api.js init    (creates .env.filen.local with new keys)
//         node filen-api.js login   (asks for e-mail, password and 2FA code, saves the session in var/filen/session.json)
// Start:  pnpm filen                (reads .env.filen.local)
// Listens on 127.0.0.1 only. Only /f/... is reachable from outside, through nginx on the same server.
//
// GET / prints the endpoint list below as plain text.
//
// Log: every request, upload, download from Filen and delete, as one line on the console and in
// var/log/filen.log (FILEN_LOG_FILE, empty = console only).
//
// Signature for /f/: sig = hex(HMAC-SHA256(FILEN_SIGNING_KEY, "<storageKey>\n<exp>")), exp = Unix seconds.
// Create a test link: node filen-api.js sign <storageKey>

import crypto from 'node:crypto';
import fs from 'node:fs';
import fsp from 'node:fs/promises';
import path from 'node:path';
import readline from 'node:readline/promises';
import { Readable } from 'node:stream';
import { pipeline } from 'node:stream/promises';
import express from 'express';
import FilenPackage from '@filen/sdk';

const { FilenSDK } = FilenPackage;

const ENDPOINTS = `Endpoints
  GET    /                         -          This list
  GET    /health                   API key    Check the Filen login, show used and free storage
  PUT    /files/<storageKey>       API key    Upload a file (body = raw bytes, header X-Checksum-Sha256)
  DELETE /files/<storageKey>       API key    Delete a file (moves it to the Filen trash; missing file = 204)
  GET    /files/<storageKey>       API key    Deliver a file (Range)
  GET    /f/<storageKey>?exp&sig   Signature  Deliver a file (Range), target of the 302 from /media/UUID.ext
  GET    /debug/probe/<storageKey> API key    Read the start, middle and end of a file at Filen and measure the time

API key: header "Authorization: Bearer <FILEN_API_KEY>"
`;

const config = {
    host: '127.0.0.1',
    port: Number(process.env.FILEN_PORT ?? 3101),
    apiKey: process.env.FILEN_API_KEY ?? '',
    signingKey: process.env.FILEN_SIGNING_KEY ?? '',
    publicBaseUrl: (process.env.FILEN_PUBLIC_BASE_URL ?? 'http://127.0.0.1:3101').replace(/\/$/, ''),
    remoteRoot: (process.env.FILEN_REMOTE_ROOT ?? '/podcast').replace(/\/$/, ''),
    sessionFile: path.resolve(process.env.FILEN_SESSION_FILE ?? 'var/filen/session.json'),
    tmpDir: path.resolve(process.env.FILEN_TMP_DIR ?? 'var/filen/tmp'),
    logFile: process.env.FILEN_LOG_FILE === '' ? null : path.resolve(process.env.FILEN_LOG_FILE ?? 'var/log/filen.log'),
    maxUploadBytes: Number(process.env.FILEN_MAX_UPLOAD_BYTES ?? 1024 ** 3),
    deletePermanently: process.env.FILEN_DELETE_PERMANENT === '1',
};

const MIME_TYPES = {
    mp3: 'audio/mpeg', m4a: 'audio/mp4', aac: 'audio/aac', ogg: 'audio/ogg', opus: 'audio/ogg', wav: 'audio/wav',
    jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp',
};

// The fields that FilenSDK.login() puts into sdk.config. With them the SDK works without the password.
const SESSION_FIELDS = ['email', 'userId', 'apiKey', 'masterKeys', 'publicKey', 'privateKey', 'authVersion', 'baseFolderUUID'];

// ---------------------------------------------------------------------------------------------------------------
// Filen

let filen = null;

function createSdk(session = {}) {
    return new FilenSDK({
        ...session,
        metadataCache: true,
        connectToSocket: false,
        tmpPath: config.tmpDir,
    });
}

async function loadSession() {
    const raw = await fsp.readFile(config.sessionFile, 'utf8').catch(() => null);
    if (!raw) {
        return null;
    }
    const session = JSON.parse(raw);
    return session.apiKey && Array.isArray(session.masterKeys) && session.masterKeys.length > 0 ? session : null;
}

let loginState = { ok: false, checkedAt: 0, error: 'not checked yet' };

async function ensureLogin(force = false) {
    if (!force && loginState.ok && Date.now() - loginState.checkedAt < 10 * 60 * 1000) {
        return;
    }
    try {
        // statfs asks the API for the storage numbers: it fails if the API key is no longer valid.
        const info = await filen.fs().statfs();
        loginState = { ok: true, checkedAt: Date.now(), error: null, used: info.used, max: info.max };
    } catch (error) {
        loginState = { ok: false, checkedAt: Date.now(), error: describeError(error) };
        throw httpError(503, `Filen not reachable or session invalid (run "node filen-api.js login"): ${loginState.error}`);
    }
}

const remotePath = (key) => `${config.remoteRoot}/${key}`;

async function getRemoteFile(key) {
    try {
        const stat = await filen.fs().stat({ path: remotePath(key) });
        return stat.type === 'file' ? stat : null;
    } catch (error) {
        if (error?.code === 'ENOENT') {
            return null;
        }
        throw error;
    }
}

function openRemoteStream(file, start, end, signal) {
    const web = filen.cloud().downloadFileToReadableStream({
        uuid: file.uuid,
        bucket: file.bucket,
        region: file.region,
        version: file.version,
        key: file.key,
        size: file.size,
        chunks: file.chunks,
        start,
        end, // inclusive
        abortSignal: signal,
    });
    return Readable.fromWeb(web);
}

// ---------------------------------------------------------------------------------------------------------------
// Delivery

// Returns { start, end } (end inclusive), null for "whole file", or false for a range outside the file.
// Only one range per request: podcast apps and browsers ask for one.
function parseRange(header, size) {
    if (typeof header !== 'string' || header === '') {
        return null;
    }
    const match = /^bytes=(\d*)-(\d*)$/.exec(header.trim());
    if (!match || (match[1] === '' && match[2] === '')) {
        return null; // invalid or multiple ranges: RFC 9110 allows to ignore the header
    }
    let start;
    let end;
    if (match[1] === '') {
        const suffix = Number(match[2]);
        if (suffix === 0) return false;
        start = Math.max(0, size - suffix);
        end = size - 1;
    } else {
        start = Number(match[1]);
        end = match[2] === '' ? size - 1 : Math.min(Number(match[2]), size - 1);
    }
    if (start >= size || start > end) {
        return false;
    }
    return { start, end };
}

async function serveFile(req, res, key) {
    const type = MIME_TYPES[path.extname(key).slice(1).toLowerCase()] ?? 'application/octet-stream';
    await ensureLogin();
    const file = await getRemoteFile(key);
    if (!file) {
        throw httpError(404, 'File does not exist');
    }

    const size = file.size;
    const etag = `"${file.uuid}"`;
    const headers = {
        'Content-Type': type,
        'Accept-Ranges': 'bytes',
        'ETag': etag,
        'Last-Modified': new Date(file.mtimeMs).toUTCString(),
        'Cache-Control': 'public, max-age=86400',
        'X-Content-Type-Options': 'nosniff',
    };

    if (req.get('if-none-match') === etag) {
        return res.status(304).set(headers).end();
    }

    // If-Range: only honour the range when the client still has the same file.
    const ifRange = req.get('if-range');
    const range = ifRange && ifRange !== etag ? null : parseRange(req.get('range'), size);
    if (range === false) {
        return res.status(416).set({ ...headers, 'Content-Range': `bytes */${size}` }).end();
    }

    const start = range ? range.start : 0;
    const end = range ? range.end : size - 1;
    const length = size === 0 ? 0 : end - start + 1;
    res.status(range ? 206 : 200).set(headers).set('Content-Length', String(length));
    if (range) {
        res.set('Content-Range', `bytes ${start}-${end}/${size}`);
    }
    if (req.method === 'HEAD' || length === 0) {
        return res.end();
    }

    const abort = new AbortController();
    res.on('close', () => abort.abort());
    const started = Date.now();
    let sent = 0;
    const body = openRemoteStream(file, start, end, abort.signal);
    body.on('data', (chunk) => { sent += chunk.length; });
    try {
        await pipeline(body, res);
    } catch (error) {
        if (!abort.signal.aborted) throw error;
    }
    log('filen-download', abort.signal.aborted && sent < length ? 'aborted by client' : 'done', {
        file: key, bytes: `${start}-${end}`, sent: formatBytes(sent), duration: `${Date.now() - started}ms`,
    });
    // Content-Length is already out: if the SDK ended early, close the connection so that the client sees the error.
    if (sent < length && !abort.signal.aborted) {
        log('filen-download', 'short', { file: key, expected: length, sent });
        res.destroy();
    }
}

// ---------------------------------------------------------------------------------------------------------------
// HTTP

const app = express();
app.disable('x-powered-by');
app.disable('etag'); // serveFile sets its own ETag (the Filen file UUID)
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
    await ensureLogin(true);
    res.json({
        ok: true,
        account: filen.config.email,
        used: formatBytes(loginState.used),
        max: formatBytes(loginState.max),
        root: config.remoteRoot,
    });
}));

app.put('/files/*key', requireApiKey, route(async (req, res) => {
    const key = storageKey(req);
    const expectedSha = String(req.get('x-checksum-sha256') ?? '').toLowerCase();
    if (!/^[0-9a-f]{64}$/.test(expectedSha)) {
        throw httpError(400, 'Header X-Checksum-Sha256 missing');
    }
    await ensureLogin();
    if (await getRemoteFile(key)) {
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
        if (size === 0) {
            throw httpError(422, 'Filen does not accept empty files');
        }

        const started = Date.now();
        log('upload', 'start', { file: key, target: remotePath(key), size: formatBytes(size) });
        let item;
        try {
            // upload() creates missing folders, splits the file into 1 MiB chunks and encrypts them.
            item = await filen.fs().upload({ path: remotePath(key), source: tmp });
        } catch (error) {
            log('upload', 'failed', { file: key, target: remotePath(key), error: describeError(error) });
            throw error;
        }
        const seconds = (Date.now() - started) / 1000;
        const mbit = +((size * 8) / 1e6 / seconds).toFixed(2);
        log('upload', 'done', {
            file: key, target: remotePath(key), size: formatBytes(size), uuid: item?.uuid,
            duration: `${seconds.toFixed(1)}s`, speed: `${mbit}Mbit/s`,
        });
        res.status(201).json({ path: remotePath(key), uuid: item?.uuid, size, seconds, mbitPerSecond: mbit });
    } finally {
        await fsp.rm(tmp, { force: true });
    }
}));

app.delete('/files/*key', requireApiKey, route(async (req, res) => {
    const key = storageKey(req);
    await ensureLogin();
    if (await getRemoteFile(key)) {
        try {
            await filen.fs().unlink({ path: remotePath(key), permanent: config.deletePermanently });
        } catch (error) {
            log('delete', 'failed', { file: key, target: remotePath(key), error: describeError(error) });
            throw httpError(502, `Delete failed: ${describeError(error)}`);
        }
        log('delete', 'done', { file: key, target: remotePath(key), permanent: config.deletePermanently });
    } else {
        log('delete', 'not found', { file: key, target: remotePath(key) });
    }
    res.status(204).end();
}));

const serve = route(async (req, res) => {
    await serveFile(req, res, storageKey(req));
});
app.get('/files/*key', requireApiKey, serve);
app.get('/f/*key', requireSignature, serve);

// Reads 64 KiB at the start, in the middle and at the end of the file and checks the length. Shows how long
// a seek takes (first byte of a range = at least one 1 MiB chunk from Filen, decrypted).
app.get('/debug/probe/*key', requireApiKey, route(async (req, res) => {
    const key = storageKey(req);
    await ensureLogin();
    const file = await getRemoteFile(key);
    if (!file) throw httpError(404, 'File does not exist');

    const span = Math.min(64 * 1024, file.size);
    const mid = Math.max(0, Math.floor(file.size / 2) - Math.floor(span / 2));
    const cases = { start: [0, span - 1], middle: [mid, mid + span - 1], end: [file.size - span, file.size - 1] };
    const result = { key, size: file.size, chunks: file.chunks, uuid: file.uuid, region: file.region, ranges: {} };
    for (const [name, [start, end]] of Object.entries(cases)) {
        const started = Date.now();
        try {
            let bytes = 0;
            for await (const chunk of openRemoteStream(file, start, end, AbortSignal.timeout(60000))) bytes += chunk.length;
            result.ranges[name] = { range: `${start}-${end}`, expected: end - start + 1, received: bytes, ok: bytes === end - start + 1, ms: Date.now() - started };
        } catch (error) {
            result.ranges[name] = { range: `${start}-${end}`, error: describeError(error), ms: Date.now() - started };
        }
    }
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
    const units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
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

function signUrl(key, ttlSeconds = 24 * 3600) {
    const exp = Math.floor(Date.now() / 1000) + ttlSeconds;
    const sig = crypto.createHmac('sha256', config.signingKey).update(`${key}\n${exp}`).digest('hex');
    return `${config.publicBaseUrl}/f/${key.split('/').map(encodeURIComponent).join('/')}?exp=${exp}&sig=${sig}`;
}

// Asks on the terminal. With hidden = true the typed characters are not shown (password).
async function ask(question, hidden = false) {
    const rl = readline.createInterface({ input: process.stdin, output: process.stdout, terminal: true });
    if (hidden) {
        rl._writeToOutput = (text) => {
            if (text.includes(question)) process.stdout.write(question);
        };
    }
    try {
        return (await rl.question(question)).trim();
    } finally {
        if (hidden) process.stdout.write('\n');
        rl.close();
    }
}

async function login() {
    const email = await ask('Filen e-mail: ');
    const password = await ask('Filen password (not stored): ', true);
    const twoFactorCode = await ask('2FA code (empty if 2FA is off): ');
    const sdk = createSdk();
    await sdk.login({ email, password, twoFactorCode: twoFactorCode || undefined });
    const session = Object.fromEntries(SESSION_FIELDS.map((name) => [name, sdk.config[name]]));
    await fsp.mkdir(path.dirname(config.sessionFile), { recursive: true });
    await fsp.writeFile(config.sessionFile, JSON.stringify(session, null, 2), { mode: 0o600 });
    console.log(`Logged in as ${session.email}. Session saved in ${config.sessionFile}.`);
    console.log('The session contains the API key and the master keys of the account: keep the file private.');
}

// ---------------------------------------------------------------------------------------------------------------
// Start

const [command, arg] = process.argv.slice(2);

if (command === 'sign') {
    if (!config.signingKey || !arg) {
        console.error('Usage: node filen-api.js sign <storageKey>   (FILEN_SIGNING_KEY must be set)');
        process.exit(1);
    }
    console.log(signUrl(arg));
} else if (command === 'init') {
    // Creates .env.filen.local with new keys (ignored by git). An existing file is left alone.
    if (fs.existsSync('.env.filen.local')) {
        console.error('.env.filen.local exists already, nothing changed.');
        process.exit(1);
    }
    fs.writeFileSync('.env.filen.local', [
        '# Symfony sends it as "Authorization: Bearer ..." (upload, delete, health)',
        `FILEN_API_KEY=${crypto.randomBytes(32).toString('hex')}`,
        '# Signs the public links /f/... (Symfony needs the same value)',
        `FILEN_SIGNING_KEY=${crypto.randomBytes(32).toString('hex')}`,
        'FILEN_PORT=3101',
        '# Public address of nginx in front of the service (used by "sign")',
        'FILEN_PUBLIC_BASE_URL=http://127.0.0.1:3101',
        '# Folder at Filen that holds all files of the app',
        'FILEN_REMOTE_ROOT=/podcast',
        '# 1 = delete files at once, otherwise they go to the Filen trash',
        'FILEN_DELETE_PERMANENT=0',
        '',
    ].join('\n'), { mode: 0o600 });
    console.log('.env.filen.local created. Now run: node filen-api.js login');
} else if (command === 'login') {
    try {
        await login();
        process.exit(0);
    } catch (error) {
        console.error(`Login failed: ${describeError(error)}`);
        process.exit(1);
    }
} else {
    const missing = ['FILEN_API_KEY', 'FILEN_SIGNING_KEY'].filter((name) => !process.env[name]);
    if (missing.length) {
        console.error(`Missing: ${missing.join(', ')}. See .env.filen.local (node filen-api.js init creates it).`);
        process.exit(1);
    }
    const session = await loadSession();
    if (!session) {
        console.error(`No Filen session in ${config.sessionFile}. Run: node filen-api.js login`);
        process.exit(1);
    }
    filen = createSdk(session);
    await fsp.mkdir(config.tmpDir, { recursive: true });
    if (config.logFile) {
        await fsp.mkdir(path.dirname(config.logFile), { recursive: true });
        logStream = fs.createWriteStream(config.logFile, { flags: 'a' });
    }
    app.listen(config.port, config.host, () => {
        log('start', `Filen service on http://${config.host}:${config.port}`, { log: config.logFile ?? 'console only', account: session.email });
        ensureLogin().then(
            () => log('start', 'Filen login ok', { used: formatBytes(loginState.used), max: formatBytes(loginState.max) }),
            (error) => log('start', 'Filen login failed', { error: error.message }),
        );
    });
}
