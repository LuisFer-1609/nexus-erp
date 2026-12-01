// Puente de WhatsApp de Nexus.
//
// Cada usuario vincula SU WhatsApp escaneando un QR (Dispositivos vinculados) y
// conversa con Nexus en su chat «Mensaje para mí». Si el dueño lo activa, también
// se puede invocar a Nexus en otros chats y grupos con un mensaje que empiece con
// «Nexus»; lo que puede consultar cada persona lo decide Laravel. Laravel habla con
// este servicio por HTTP local y el puente le pasa los mensajes; el puente nunca se
// expone a internet.
//
//   POST   /sessions/:id/start   inicia (o reanuda) la sesión y empieza a generar el QR
//   GET    /sessions/:id         estado: disconnected | connecting | qr | connected (+ qr, phone)
//   DELETE /sessions/:id         cierra la sesión en WhatsApp y borra las credenciales
//   POST   /sessions/:id/settings  ajustes del dueño ({ invocation_enabled })
//   GET    /health               estado del servicio y cuántas sesiones hay
//
// Todas las rutas (salvo /health) exigen el encabezado `x-bridge-token`.
import { timingSafeEqual } from 'node:crypto';
import { access, mkdir, readdir, rm } from 'node:fs/promises';
import { createServer } from 'node:http';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import makeWASocket, {
    Browsers,
    DisconnectReason,
    downloadMediaMessage,
    fetchLatestWaWebVersion,
    useMultiFileAuthState,
} from '@whiskeysockets/baileys';
import pino from 'pino';
import QRCode from 'qrcode';
import { createMessageHandler } from './handler.mjs';
import { createSentTracker, invocationContext, ownJids } from './lib.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const PORT = Number(process.env.WHATSAPP_BRIDGE_PORT ?? 3100);
const TOKEN = process.env.WHATSAPP_BRIDGE_TOKEN ?? '';
const APP_URL = String(
    process.env.WHATSAPP_APP_URL ??
        process.env.APP_URL ??
        'http://127.0.0.1:8000',
).replace(/\/+$/, '');
const AUTH_DIR =
    process.env.WHATSAPP_AUTH_DIR ??
    join(here, '..', 'storage', 'app', 'private', 'whatsapp');
const logger = pino({ level: process.env.WHATSAPP_LOG_LEVEL ?? 'silent' });

/** Nexus puede tardar en responder (consultas, reportes PDF). */
const REPLY_TIMEOUT_MS = 180_000;
/** Contador de reintentos de descifrado compartido por todas las sesiones (lo pide Baileys). */
const retryCounter = (() => {
    const store = new Map();

    return {
        get: (key) => store.get(key),
        set: (key, value) => {
            store.set(key, value);

            if (store.size > 5_000) {
                store.delete(store.keys().next().value);
            }
        },
        del: (key) => store.delete(key),
        flushAll: () => store.clear(),
    };
})();

/** Mensajes recibidos mientras el puente estaba apagado: solo se atienden si son recientes. */
const OFFLINE_WINDOW_SECONDS = 5 * 60;
const MAX_RETRY_DELAY_MS = 30_000;

if (TOKEN.length < 16) {
    console.error(
        'Define WHATSAPP_BRIDGE_TOKEN (mínimo 16 caracteres) en el entorno.',
    );
    process.exit(1);
}

/**
 * Una sesión por usuario de Nexus (el id es el id del usuario).
 * @type {Map<string, {
 *   status: string, qr: string|null, phone: string|null, socket: any,
 *   starting: boolean, stopped: boolean, generation: number, retries: number,
 *   timer: any, sent: ReturnType<typeof createSentTracker>, queue: Promise<void>
 * }>}
 */
const sessions = new Map();

const isValidId = (id) => /^\d{1,12}$/.test(id);
const log = (id, ...args) => console.log(`[usuario ${id}]`, ...args);
const logError = (id, ...args) => console.error(`[usuario ${id}]`, ...args);

function snapshot(id) {
    const s = sessions.get(id);

    return {
        status: s?.status ?? 'disconnected',
        qr: s?.status === 'qr' ? s.qr : null,
        phone: s?.phone ?? null,
    };
}

function sessionFor(id) {
    let session = sessions.get(id);

    if (!session) {
        session = {
            status: 'disconnected',
            qr: null,
            phone: null,
            socket: null,
            starting: false,
            stopped: false,
            generation: 0,
            retries: 0,
            timer: null,
            sent: createSentTracker(),
            queue: Promise.resolve(),
            // Ajustes del dueño (se cargan de Nexus al conectar y cuando cambian).
            settings: { invocation: false },
            groupNames: new Map(),
        };
        sessions.set(id, session);
    }

    return session;
}

// ---------------------------------------------------------------------------
// Comunicación con Laravel
// ---------------------------------------------------------------------------

async function callApp(path, body, timeoutMs = 10_000) {
    const response = await fetch(`${APP_URL}/api/whatsapp/${path}`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'x-bridge-token': TOKEN,
        },
        body: JSON.stringify(body),
        signal: AbortSignal.timeout(timeoutMs),
    });
    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
        const error = new Error(data?.message ?? `HTTP ${response.status}`);
        error.status = response.status;
        error.data = data;
        throw error;
    }

    return data;
}

/** Refleja el estado del vínculo en Nexus (para que la pantalla lo muestre al día). */
function notifyStatus(id, status, phone = null) {
    void callApp('evento', { user_id: Number(id), status, phone }).catch(
        (error) =>
            logError(
                id,
                'No se pudo avisar a Nexus del estado:',
                error.message,
            ),
    );
}

// ---------------------------------------------------------------------------
// Conexión con WhatsApp
// ---------------------------------------------------------------------------

/** Inicia la sesión si no está ya en marcha (lo llama la pantalla de Nexus). */
async function start(id) {
    const session = sessionFor(id);

    if (
        session.starting ||
        ['connecting', 'qr', 'connected'].includes(session.status)
    ) {
        return;
    }

    session.stopped = false;
    session.retries = 0;
    await connect(id);
}

/** Crea el socket de WhatsApp. Se usa al iniciar y en cada reconexión. */
async function connect(id) {
    const session = sessionFor(id);

    if (session.stopped || session.starting) {
        return;
    }

    clearTimeout(session.timer);
    session.starting = true;
    session.status = 'connecting';
    const generation = ++session.generation;

    try {
        const dir = join(AUTH_DIR, id);
        await mkdir(dir, { recursive: true });
        const { state, saveCreds } = await useMultiFileAuthState(dir);
        // Versión actual de WhatsApp Web: con una antigua la conexión se rechaza (405).
        const { version } = await fetchLatestWaWebVersion();

        const socket = makeWASocket({
            version,
            auth: state,
            logger,
            browser: Browsers.macOS('Nexus ERP'),
            printQRInTerminal: false,
            syncFullHistory: false,
            markOnlineOnConnect: false,
            // Si otro teléfono no logra descifrar un mensaje de Nexus (frecuente en grupos),
            // lo pide de nuevo: estos dos ajustes permiten reenviarlo sin repetir intentos.
            getMessage: async (key) => session.sent.get(key.id) ?? undefined,
            msgRetryCounterCache: retryCounter,
        });

        session.socket = socket;
        socket.ev.on('creds.update', saveCreds);

        socket.ev.on('connection.update', (update) =>
            onConnectionUpdate(id, generation, socket, state, update),
        );

        socket.ev.on('messages.upsert', (event) =>
            onMessages(id, generation, socket, event),
        );
    } catch (error) {
        logError(id, 'No se pudo iniciar la sesión:', error?.message ?? error);
        session.status = 'disconnected';
        scheduleReconnect(id);
    } finally {
        session.starting = false;
    }
}

function scheduleReconnect(id) {
    const session = sessionFor(id);

    if (session.stopped) {
        return;
    }

    const delay = Math.min(MAX_RETRY_DELAY_MS, 2_000 * 2 ** session.retries);
    session.retries++;
    session.status = 'connecting';
    clearTimeout(session.timer);
    session.timer = setTimeout(() => void connect(id), delay);
}

async function onConnectionUpdate(id, generation, socket, state, update) {
    const session = sessionFor(id);

    // Eventos de un socket viejo (ya reemplazado por una reconexión): se ignoran.
    if (generation !== session.generation) {
        return;
    }

    if (update.qr) {
        session.qr = await QRCode.toDataURL(update.qr, {
            margin: 1,
            width: 280,
        });
        session.status = 'qr';
    }

    if (update.connection === 'open') {
        session.status = 'connected';
        session.qr = null;
        session.retries = 0;
        session.phone =
            (socket.user?.id ?? '').split(':')[0].split('@')[0] || null;
        log(id, `WhatsApp vinculado (${session.phone ?? 'sin número'}).`);
        notifyStatus(id, 'connected', session.phone);
        void loadSettings(id);
    }

    if (update.connection !== 'close') {
        return;
    }

    const code = update.lastDisconnect?.error?.output?.statusCode;
    const reason = update.lastDisconnect?.error?.message ?? 'sin detalle';
    log(id, `Conexión cerrada: código ${code ?? '—'} (${reason}).`);
    session.socket = null;
    session.qr = null;

    if (session.stopped) {
        return;
    }

    if (code === DisconnectReason.loggedOut) {
        // El usuario cerró la sesión desde su teléfono: se borran las credenciales.
        log(id, 'Sesión cerrada desde el teléfono.');
        session.status = 'disconnected';
        session.phone = null;
        await rm(join(AUTH_DIR, id), { recursive: true, force: true });
        notifyStatus(id, 'disconnected');

        return;
    }

    if (code === DisconnectReason.connectionReplaced) {
        // Otra instancia tomó la sesión: reintentar provocaría una pelea sin fin.
        logError(id, 'La sesión se abrió en otro lugar; se detiene aquí.');
        session.status = 'disconnected';
        notifyStatus(id, 'disconnected', session.phone);

        return;
    }

    // Nadie escaneó el QR a tiempo: se deja de generar códigos. (El código 408 también
    // significa «conexión perdida», que sí se reintenta; se distinguen por el mensaje.)
    if (!state.creds.registered && /QR refs attempts ended/i.test(reason)) {
        session.status = 'disconnected';

        return;
    }

    // Cierre transitorio (reinicio tras escanear el QR, red, etc.): se reconecta solo.
    if (code !== DisconnectReason.restartRequired) {
        log(
            id,
            `Conexión cerrada (código ${code ?? 'desconocido'}); reconectando…`,
        );
    }

    session.retries =
        code === DisconnectReason.restartRequired ? 0 : session.retries;
    scheduleReconnect(id);
}

async function stop(id) {
    const session = sessions.get(id);

    if (session) {
        session.stopped = true;
        session.generation++;
        clearTimeout(session.timer);

        try {
            await session.socket?.logout();
        } catch {
            // Si ya estaba cerrada, solo se limpia.
        }
    }

    sessions.delete(id);
    await rm(join(AUTH_DIR, id), { recursive: true, force: true });
}

/** Al arrancar, reanuda las sesiones de los usuarios que ya tenían su WhatsApp vinculado. */
async function restoreSessions() {
    let entries = [];

    try {
        entries = await readdir(AUTH_DIR, { withFileTypes: true });
    } catch {
        return;
    }

    const ids = [];

    for (const entry of entries) {
        if (!entry.isDirectory() || !isValidId(entry.name)) {
            continue;
        }

        try {
            await access(join(AUTH_DIR, entry.name, 'creds.json'));
            ids.push(entry.name);
        } catch {
            // Carpeta sin credenciales (vínculo a medias): se ignora.
        }
    }

    for (const [index, id] of ids.entries()) {
        // Escalonado para no abrir todas las conexiones a la vez.
        setTimeout(() => void start(id), index * 1_500);
    }

    if (ids.length > 0) {
        console.log(`Reanudando ${ids.length} sesión(es) vinculada(s)…`);
    }
}

// ---------------------------------------------------------------------------
// Mensajes: el usuario escribe en «Mensaje para mí» y Nexus responde ahí
// ---------------------------------------------------------------------------

function onMessages(id, generation, socket, { messages, type }) {
    const session = sessionFor(id);

    if (generation !== session.generation) {
        return;
    }

    const now = Math.floor(Date.now() / 1000);

    for (const message of messages ?? []) {
        const key = message?.key;

        if (!message?.message || !key?.id || session.sent.has(key.id)) {
            continue;
        }

        // Lo recibido mientras el puente estaba apagado solo se atiende si es reciente.
        const sentAt = Number(message.messageTimestamp ?? 0);
        if (type !== 'notify' && now - sentAt > OFFLINE_WINDOW_SECONDS) {
            continue;
        }

        const ctx = invocationContext(message, {
            own: ownJids(socket.user),
            ownerName: socket.user?.name ?? null,
            invocationEnabled: session.settings.invocation,
            isOwnSent: (messageId) => session.sent.has(messageId),
        });

        if (!ctx) {
            continue;
        }

        // Cola por usuario: los mensajes se responden en orden, uno a la vez.
        session.queue = session.queue
            .then(async () => {
                if (ctx.chat.type === 'group') {
                    ctx.chat.name = await groupName(
                        session,
                        socket,
                        ctx.chat.id,
                    );
                }

                return handleMessage(id, session, socket, message, ctx);
            })
            .catch((error) =>
                logError(
                    id,
                    'Error al atender el mensaje:',
                    error?.message ?? error,
                ),
            );
    }
}

/** Si Nexus puede responder en otros chats de esta cuenta (lo decide el dueño en Nexus). */
async function loadSettings(id) {
    try {
        const data = await callApp('ajustes', { user_id: Number(id) });
        sessionFor(id).settings.invocation = Boolean(data?.invocation_enabled);
    } catch (error) {
        logError(id, 'No se pudieron cargar los ajustes:', error.message);
    }
}

const GROUP_NAME_TTL_MS = 10 * 60 * 1000;

/** Nombre del grupo, para que Nexus sepa dónde está (con caché de 10 minutos). */
async function groupName(session, socket, jid) {
    const cached = session.groupNames.get(jid);

    if (cached && Date.now() - cached.at < GROUP_NAME_TTL_MS) {
        return cached.name;
    }

    try {
        const metadata = await socket.groupMetadata(jid);
        const name = metadata?.subject ? String(metadata.subject) : null;
        session.groupNames.set(jid, { name, at: Date.now() });

        return name;
    } catch {
        return cached?.name ?? null;
    }
}

const handleMessage = createMessageHandler({
    callApp,
    download: (message, socket) =>
        downloadMediaMessage(
            message,
            'buffer',
            {},
            { logger, reuploadRequest: socket.updateMediaMessage },
        ),
    logError,
    replyTimeoutMs: REPLY_TIMEOUT_MS,
});

// ---------------------------------------------------------------------------
// Servidor HTTP local
// ---------------------------------------------------------------------------

const authorized = (req) => {
    const given = Buffer.from(String(req.headers['x-bridge-token'] ?? ''));
    const expected = Buffer.from(TOKEN);

    return given.length === expected.length && timingSafeEqual(given, expected);
};

/** Lee un cuerpo JSON pequeño (los ajustes ocupan unos bytes). */
const readJson = (req) =>
    new Promise((resolve) => {
        let raw = '';

        req.on('data', (chunk) => {
            raw += chunk;

            if (raw.length > 4096) {
                req.destroy();
            }
        });
        req.on('end', () => {
            try {
                resolve(JSON.parse(raw || '{}'));
            } catch {
                resolve({});
            }
        });
        req.on('error', () => resolve({}));
    });

const reply = (res, status, body) => {
    res.writeHead(status, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify(body));
};

const server = createServer(async (req, res) => {
    const url = new URL(req.url ?? '/', 'http://localhost');

    if (url.pathname === '/health') {
        const connected = [...sessions.values()].filter(
            (s) => s.status === 'connected',
        ).length;

        return reply(res, 200, {
            ok: true,
            sessions: sessions.size,
            connected,
        });
    }

    if (!authorized(req)) {
        return reply(res, 401, { error: 'unauthorized' });
    }

    const match = /^\/sessions\/([^/]+)(?:\/(start|settings))?$/.exec(
        url.pathname,
    );

    if (!match || !isValidId(match[1])) {
        return reply(res, 404, { error: 'not_found' });
    }

    const [, id, action] = match;

    try {
        if (req.method === 'POST' && action === 'settings') {
            const body = await readJson(req);
            const session = sessionFor(id);
            session.settings.invocation = Boolean(body?.invocation_enabled);
            log(
                id,
                `Nexus en otros chats: ${session.settings.invocation ? 'activado' : 'desactivado'}.`,
            );

            return reply(res, 200, {
                invocation_enabled: session.settings.invocation,
            });
        }

        if (req.method === 'POST' && action === 'start') {
            await start(id);

            return reply(res, 202, snapshot(id));
        }

        if (req.method === 'GET' && !action) {
            return reply(res, 200, snapshot(id));
        }

        if (req.method === 'DELETE' && !action) {
            await stop(id);

            return reply(res, 200, snapshot(id));
        }
    } catch (error) {
        logError(id, 'Error en el puente:', error?.message ?? error);

        return reply(res, 500, { error: 'bridge_error' });
    }

    return reply(res, 405, { error: 'method_not_allowed' });
});

// Solo escucha en la máquina local.
server.listen(PORT, '127.0.0.1', () => {
    console.log(
        `Puente de WhatsApp en 127.0.0.1:${PORT} → Nexus en ${APP_URL}`,
    );
    void restoreSessions();
});
