// Funciones puras del puente (sin red ni WhatsApp), para poder probarlas aisladas.

/** Tamaño máximo de un archivo que se manda a Nexus. */
export const MAX_MEDIA_BYTES = 10 * 1024 * 1024;

/**
 * «5218711234567:12@s.whatsapp.net» → «5218711234567@s.whatsapp.net».
 * Quita el número de dispositivo para comparar cuentas.
 */
export function bareJid(jid) {
    return String(jid ?? '')
        .trim()
        .toLowerCase()
        .replace(/:\d+(?=@)/, '');
}

/** Identificadores del propio usuario: su número y, si existe, su LID. */
export function ownJids(user) {
    return [user?.id, user?.lid].filter(Boolean).map(bareJid);
}

/**
 * Nexus solo atiende el chat «Mensaje para mí» del usuario: mensajes que él
 * mismo escribe en el chat consigo mismo. Nunca responde en chats con otras personas.
 */
export function isSelfChat(key, own) {
    if (!key?.fromMe || own.length === 0) {
        return false;
    }

    return [key.remoteJid, key.remoteJidAlt]
        .filter(Boolean)
        .map(bareJid)
        .some((jid) => own.includes(jid));
}

/** Algunos mensajes vienen envueltos (efímeros, «ver una vez», editados). */
export function unwrap(message) {
    let current = message ?? null;

    for (let i = 0; i < 5 && current; i++) {
        const inner =
            current.ephemeralMessage?.message ??
            current.viewOnceMessage?.message ??
            current.viewOnceMessageV2?.message ??
            current.documentWithCaptionMessage?.message ??
            null;

        if (!inner) {
            break;
        }

        current = inner;
    }

    return current;
}

/** Texto escrito por el usuario (mensaje normal o pie de foto/documento). */
export function textOf(message) {
    const m = unwrap(message);

    return String(
        m?.conversation ??
            m?.extendedTextMessage?.text ??
            m?.imageMessage?.caption ??
            m?.documentMessage?.caption ??
            '',
    ).trim();
}

/** «audio/ogg; codecs=opus» → «audio/ogg». */
export function cleanMime(mime) {
    return String(mime ?? '')
        .split(';')[0]
        .trim()
        .toLowerCase();
}

const DOCUMENT_MIMES = new Set([
    'application/pdf',
    'text/plain',
    'text/csv',
    'text/markdown',
    'image/png',
    'image/jpeg',
    'image/webp',
]);

const AUDIO_MIMES = new Set([
    'audio/ogg',
    'audio/mpeg',
    'audio/aac',
    'audio/wav',
]);

/**
 * Archivo adjunto que Nexus puede leer: foto, documento o nota de voz.
 * Devuelve null si no hay archivo o si es de un tipo que no se procesa.
 */
export function mediaOf(message) {
    const m = unwrap(message);

    if (m?.imageMessage) {
        const mime = cleanMime(m.imageMessage.mimetype) || 'image/jpeg';

        return DOCUMENT_MIMES.has(mime)
            ? {
                  kind: 'image',
                  mime,
                  name: 'foto.jpg',
                  size: Number(m.imageMessage.fileLength ?? 0),
              }
            : null;
    }

    if (m?.documentMessage) {
        const mime = cleanMime(m.documentMessage.mimetype);

        return DOCUMENT_MIMES.has(mime)
            ? {
                  kind: 'document',
                  mime,
                  name: String(m.documentMessage.fileName ?? 'documento'),
                  size: Number(m.documentMessage.fileLength ?? 0),
              }
            : null;
    }

    if (m?.audioMessage) {
        const mime = cleanMime(m.audioMessage.mimetype) || 'audio/ogg';

        return AUDIO_MIMES.has(mime)
            ? {
                  kind: 'audio',
                  mime,
                  name: 'nota-de-voz.ogg',
                  size: Number(m.audioMessage.fileLength ?? 0),
              }
            : null;
    }

    return null;
}

/** ¿El mensaje trae un archivo de un tipo que Nexus no puede leer? */
export function hasUnsupportedMedia(message) {
    const m = unwrap(message);
    const anyMedia =
        m?.imageMessage ||
        m?.documentMessage ||
        m?.audioMessage ||
        m?.videoMessage ||
        m?.stickerMessage;

    return Boolean(anyMedia) && mediaOf(message) === null;
}

/**
 * Recuerda los ids de los mensajes que envía Nexus, para no contestarse a sí
 * mismo (sus respuestas también aparecen en el chat «Mensaje para mí»).
 */
export function createSentTracker(limit = 500) {
    const messages = new Map();

    return {
        /** @param {string} id  @param {any} [message] contenido, para reenviarlo si hace falta */
        add(id, message = null) {
            if (!id) {
                return;
            }

            messages.delete(id);
            messages.set(id, message);

            if (messages.size > limit) {
                messages.delete(messages.keys().next().value);
            }
        },
        has: (id) => messages.has(id),
        get: (id) => messages.get(id) ?? undefined,
        get size() {
            return messages.size;
        },
    };
}

// ---------------------------------------------------------------------------
// Nexus en otros chats (individuales y grupos)
// ---------------------------------------------------------------------------

/**
 * Marca invisible (U+2063, «separador invisible») al inicio de cada respuesta de Nexus
 * fuera del chat personal. No se ve en WhatsApp, pero permite reconocer sus mensajes y
 * evitar que dos Nexus en el mismo grupo se contesten entre sí.
 */
export const NEXUS_MARK = '\u2063';

/** Saludo o nada antes del nombre: «Nexus…», «Oye Nexus…», «¿Nexus…?». */
const GREETING_ONLY =
    /^[\s¡¿"'(]*(?:(?:hey|oye|hola|ok|okay|ey|buenas|buenos\s+d[ií]as|buenas\s+(?:tardes|noches))[\s,.!:]*)*$/iu;

/** Una petición justo antes del nombre: «dime nexus…», «hazme nexus…». */
const REQUEST_BEFORE =
    /(?:^|[\s¡¿])(?:dime|dame|hazme|ay[uú]dame|mu[eé]strame|expl[ií]came|m[aá]ndame|p[aá]same|genera|haz|crea|prepara|calcula|revisa|busca|mira|puedes|podr[ií]as|necesito|quiero)[\s,]*$/iu;

/** Palabras que indican que hablan DE Nexus, no A Nexus: «el sistema nexus», «a nexus». */
const ABOUT_BEFORE =
    /(?:^|\s)(?:el|la|los|las|del|al|de|a|con|en|sobre|por|para|que|sistema|plataforma|app|aplicaci[oó]n|bot|asistente|mi|tu|su|este|ese|esta|esa|como|usar|uso|usando|probar|probando|abrir|instal[eé]|instalar)\s*$/iu;

/** Lo que sigue al nombre cuando se usa para llamarlo: puntuación, cortesía o fin del texto. */
const VOCATIVE_AFTER =
    /^\s*(?:[,;:!?¡¿.…)]|(?:porfa|por\s+favor|plis|pls|gracias)\b|$)/iu;

const NAME = /(^|[^\p{L}\p{N}_@])(@?)nexus(?![\p{L}\p{N}_])/giu;

/**
 * ¿El mensaje le habla a Nexus? Se reconoce su nombre al inicio, al final o en medio
 * cuando se usa para llamarlo («¿cuántos leads hay, Nexus?», «dime nexus cuántos…»),
 * y siempre con «@nexus». No se activa cuando solo hablan de él («el sistema nexus está
 * lento», «le pregunté a nexus»). Devuelve el texto sin el nombre.
 */
export function parseInvocation(text) {
    const value = String(text ?? '');

    for (const match of value.matchAll(NAME)) {
        const start = match.index + match[1].length;
        const end = match.index + match[0].length;
        const mention = match[2] === '@';
        const before = value.slice(0, start);
        const after = value.slice(end);

        const atStart = GREETING_ONLY.test(before);
        const called =
            mention ||
            atStart ||
            /[,;:!?.¡¿]\s*$/u.test(before) ||
            (VOCATIVE_AFTER.test(after) && !ABOUT_BEFORE.test(before)) ||
            REQUEST_BEFORE.test(before);

        if (!called) {
            continue;
        }

        return {
            invoked: true,
            rest: withoutName(atStart ? '' : before, after),
        };
    }

    return { invoked: false, rest: value.trim() };
}

/** Une lo que había antes y después del nombre, sin comas ni espacios sobrantes. */
function withoutName(before, after) {
    const head = before.replace(/[\s,;:]+$/u, '');
    const tail = after.replace(/^[\s,;:-]+/u, '');

    if (head === '') {
        return tail.replace(/^[.!]+\s*/u, '').trim();
    }

    return (/^[?!.…)]/u.test(tail) ? head + tail : `${head} ${tail}`).trim();
}

/**
 * Respuestas de Nexus (de esta cuenta o de otra persona que también tenga Nexus en el
 * mismo grupo): nunca se atienden, para que dos Nexus no se contesten entre sí.
 */
export function isNexusReply(text) {
    const value = String(text ?? '');

    // También reconoce la firma anterior («🤖 *Nexus*») de mensajes ya enviados.
    return value.startsWith(NEXUS_MARK) || value.trimStart().startsWith('🤖');
}

/** Menciones (@persona) del mensaje, normalizadas. */
export function mentionsOf(message) {
    const ids = contextInfoOf(message)?.mentionedJid ?? [];

    return [...new Set(ids.map(bareJid).filter(Boolean))];
}

/** «group», «direct» o null (estados, canales, listas de difusión: se ignoran). */
export function chatKind(jid) {
    const value = String(jid ?? '');

    if (value.endsWith('@g.us')) {
        return 'group';
    }

    if (value.endsWith('@s.whatsapp.net') || value.endsWith('@lid')) {
        return 'direct';
    }

    return null;
}

/** Datos de contexto del mensaje (a qué mensaje responde, menciones…). */
export function contextInfoOf(message) {
    const m = unwrap(message);

    return (
        m?.extendedTextMessage?.contextInfo ??
        m?.imageMessage?.contextInfo ??
        m?.documentMessage?.contextInfo ??
        m?.audioMessage?.contextInfo ??
        m?.videoMessage?.contextInfo ??
        null
    );
}

/**
 * Mensaje al que se está respondiendo (si lo hay): su id, quién lo escribió, su
 * contenido (para descargar una foto o documento citado) y su texto.
 */
export function quotedOf(message) {
    const info = contextInfoOf(message);

    if (!info?.stanzaId || !info.quotedMessage) {
        return null;
    }

    return {
        id: info.stanzaId,
        participant: info.participant ?? null,
        message: info.quotedMessage,
        text: textOf(info.quotedMessage),
    };
}

/**
 * Decide si Nexus debe atender un mensaje y con qué contexto. Devuelve null si no.
 *
 *  - Chat «Mensaje para mí» del dueño: siempre.
 *  - Otros chats y grupos: solo si el dueño lo activó, y solo cuando el mensaje empieza
 *    con «Nexus» (o menciona @nexus) o responde a un mensaje de este Nexus.
 *
 * @param {any} message  Mensaje de Baileys.
 * @param {{ own: string[], ownerName?: string|null, invocationEnabled: boolean, isOwnSent: (id: string) => boolean }} options
 */
export function invocationContext(
    message,
    { own, ownerName = null, invocationEnabled, isOwnSent },
) {
    const key = message?.key;

    if (!key?.remoteJid) {
        return null;
    }

    const raw = textOf(message.message);
    const quoted = quotedOf(message.message);
    const quotedFromNexus = Boolean(
        quoted &&
        (isOwnSent(quoted.id) ||
            (isNexusReply(quoted.text) &&
                own.includes(bareJid(quoted.participant)))),
    );
    const withOrigin = quoted
        ? { ...quoted, fromNexus: quotedFromNexus }
        : null;

    const owner = { name: ownerName || null };

    if (isSelfChat(key, own)) {
        return {
            chat: { type: 'self', id: key.remoteJid, name: null },
            sender: { name: ownerName || null, is_owner: true, ids: own },
            owner,
            text: raw,
            quoted: withOrigin,
            mentions: [],
        };
    }

    if (!invocationEnabled) {
        return null;
    }

    const kind = chatKind(key.remoteJid);

    if (!kind || isNexusReply(raw)) {
        return null;
    }

    const invocation = parseInvocation(raw);

    if (!invocation.invoked && !quotedFromNexus) {
        return null;
    }

    const fromOwner = Boolean(key.fromMe);
    const senderName = fromOwner
        ? ownerName || null
        : (message.pushName ?? null);
    // Quien escribe: en un grupo, el participante; en un chat individual, la otra persona.
    // Se envían su número y su LID (si los hay) para reconocerlo aunque cambie la forma.
    const senderIds = fromOwner
        ? own
        : [
              ...new Set(
                  (kind === 'group'
                      ? [key.participant, key.participantAlt]
                      : [key.remoteJid, key.remoteJidAlt]
                  )
                      .filter(Boolean)
                      .map(bareJid),
              ),
          ];

    return {
        chat: {
            type: kind,
            id: key.remoteJid,
            // En un chat individual, el nombre del chat es el de la otra persona.
            name: kind === 'direct' && !fromOwner ? senderName : null,
        },
        sender: { name: senderName, is_owner: fromOwner, ids: senderIds },
        owner,
        text: invocation.invoked ? invocation.rest : raw,
        quoted: withOrigin,
        mentions: mentionsOf(message.message),
    };
}
