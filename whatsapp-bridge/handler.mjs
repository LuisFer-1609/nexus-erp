// Atención de un mensaje en el que invocan a Nexus: se lo pasa a Laravel y responde.
// Las dependencias (llamada a Laravel y descarga de archivos) se inyectan para poder
// probarlo sin WhatsApp.
import {
    MAX_MEDIA_BYTES,
    NEXUS_MARK,
    hasUnsupportedMedia,
    mediaOf,
    textOf,
} from './lib.mjs';

export const TEXTS = {
    unsupported:
        'Por ahora puedo leer texto, fotos, documentos PDF y notas de voz. Ese tipo de archivo no lo puedo abrir.',
    tooLarge:
        'Ese archivo pesa más de 10 MB y no lo puedo procesar. Prueba con uno más ligero.',
    tooFast: 'Vas muy rápido 🙂 Espera un momento y vuelve a escribirme.',
    unavailable:
        'Nexus no está disponible en este momento. Intenta de nuevo en unos minutos.',
};

/**
 * Contexto de un mensaje del chat «Mensaje para mí» (el único caso sin invocación).
 */
export function selfContext(message) {
    return {
        chat: { type: 'self', id: message.key.remoteJid, name: null },
        sender: { name: null, is_owner: true, ids: [] },
        owner: { name: null },
        text: textOf(message.message),
        quoted: null,
        mentions: [],
    };
}

/**
 * @param {{
 *   callApp: (path: string, body: object, timeoutMs: number) => Promise<any>,
 *   download: (message: any, socket: any) => Promise<Buffer>,
 *   logError?: (id: string, ...args: any[]) => void,
 *   replyTimeoutMs?: number,
 * }} deps
 */
export function createMessageHandler({
    callApp,
    download,
    logError = () => {},
    replyTimeoutMs = 180_000,
}) {
    async function send(session, socket, chat, content, options) {
        const sent = await socket.sendMessage(chat, content, options);
        // Se guarda el contenido para reenviarlo si otro teléfono no logra descifrarlo.
        session.sent.add(sent?.key?.id, sent?.message ?? null);

        return sent;
    }

    async function react(session, socket, chat, key, emoji) {
        try {
            await send(session, socket, chat, { react: { text: emoji, key } });
        } catch {
            // La reacción es solo un indicador visual.
        }
    }

    /**
     * @param {any} ctx  Dónde y quién: { chat: {type, id, name}, sender: {name, is_owner}, text, quoted }.
     */
    return async function handleMessage(
        id,
        session,
        socket,
        message,
        ctx = selfContext(message),
    ) {
        const chat = message.key.remoteJid;
        const isSelf = ctx.chat.type === 'self';
        const text = String(ctx.text ?? '').trim();

        // Fuera del chat personal cita el mensaje al que responde y lleva la marca invisible.
        const write = (body) =>
            send(
                session,
                socket,
                chat,
                { text: isSelf ? body : `${NEXUS_MARK}${body}` },
                isSelf ? undefined : { quoted: message },
            );

        // El archivo puede venir en el mensaje o en el mensaje al que responde.
        let media = mediaOf(message.message);
        let source = message;

        if (!media && ctx.quoted?.message) {
            media = mediaOf(ctx.quoted.message);
            source = media
                ? {
                      key: {
                          remoteJid: chat,
                          id: ctx.quoted.id,
                          participant: ctx.quoted.participant ?? undefined,
                      },
                      message: ctx.quoted.message,
                  }
                : message;
        }

        const quotedText = String(ctx.quoted?.text ?? '').trim();

        if (!text && !media && !quotedText) {
            if (hasUnsupportedMedia(message.message)) {
                await write(TEXTS.unsupported);

                return;
            }

            // En el chat personal un mensaje vacío no se responde; fuera, «Nexus» a secas saluda.
            if (isSelf) {
                return;
            }
        }

        // «⏳» sobre el mensaje mientras Nexus trabaja; se quita al responder.
        await react(session, socket, chat, message.key, '⏳');

        try {
            const attachments = [];

            if (media) {
                if (media.size > MAX_MEDIA_BYTES) {
                    await write(TEXTS.tooLarge);

                    return;
                }

                const buffer = await download(source, socket);

                if (buffer.length > MAX_MEDIA_BYTES) {
                    await write(TEXTS.tooLarge);

                    return;
                }

                attachments.push({
                    kind: media.kind,
                    mime: media.mime,
                    name: media.name,
                    data: buffer.toString('base64'),
                });
            }

            const answer = await callApp(
                'entrante',
                {
                    user_id: Number(id),
                    message_id: message.key.id,
                    text,
                    attachments,
                    chat: ctx.chat,
                    sender: ctx.sender,
                    owner: ctx.owner ?? { name: null },
                    mentions: ctx.mentions ?? [],
                    quoted: quotedText
                        ? {
                              text: quotedText,
                              from_nexus: Boolean(ctx.quoted?.fromNexus),
                          }
                        : null,
                },
                replyTimeoutMs,
            );

            if (answer?.settings && session.settings) {
                session.settings.invocation = Boolean(
                    answer.settings.invocation_enabled,
                );
            }

            if (answer?.reply) {
                await write(String(answer.reply));
            }

            for (const document of answer?.documents ?? []) {
                await send(
                    session,
                    socket,
                    chat,
                    {
                        document: Buffer.from(String(document.data), 'base64'),
                        mimetype: document.mime ?? 'application/pdf',
                        fileName: document.name ?? 'reporte.pdf',
                    },
                    isSelf ? undefined : { quoted: message },
                );
            }
        } catch (error) {
            logError(id, 'Nexus no respondió:', error?.message ?? error);

            const reply =
                error?.data?.reply ||
                (error?.status === 429 ? TEXTS.tooFast : TEXTS.unavailable);

            await write(reply).catch(() => {});
        } finally {
            await react(session, socket, chat, message.key, '');
        }
    };
}
