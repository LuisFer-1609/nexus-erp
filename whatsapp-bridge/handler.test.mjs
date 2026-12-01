import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { TEXTS, createMessageHandler } from './handler.mjs';
import { createSentTracker } from './lib.mjs';

const CHAT = '5218711234567@s.whatsapp.net';

/** WhatsApp falso: guarda lo que se envía y devuelve ids como los reales. */
function fakeSocket() {
    let n = 0;
    const sent = [];

    return {
        sent,
        async sendMessage(jid, content, options) {
            sent.push({ jid, content, options });

            return { key: { id: `NEXUS-${++n}` } };
        },
    };
}

const session = () => ({ sent: createSentTracker() });
const incoming = (message, id = 'MSG-1') => ({
    key: { id, fromMe: true, remoteJid: CHAT },
    message,
});

function handler({ answer, error, buffer } = {}) {
    const calls = { app: [], download: 0 };

    const handle = createMessageHandler({
        callApp: async (path, body) => {
            calls.app.push({ path, body });

            if (error) {
                throw error;
            }

            return answer ?? { reply: 'ok', documents: [] };
        },
        download: async () => {
            calls.download++;

            return buffer ?? Buffer.from('archivo');
        },
    });

    return { handle, calls };
}

const texts = (socket) =>
    socket.sent
        .filter((s) => s.content.text !== undefined)
        .map((s) => s.content.text);
const reactions = (socket) =>
    socket.sent.filter((s) => s.content.react).map((s) => s.content.react.text);

void describe('manejo de mensajes del chat «Mensaje para mí»', () => {
    void it('pasa el texto a Nexus como el usuario y responde en el mismo chat', async () => {
        const { handle, calls } = handler({
            answer: { reply: 'Tienes *12 leads*.', documents: [] },
        });
        const socket = fakeSocket();
        const s = session();

        await handle(
            '7',
            s,
            socket,
            incoming({ conversation: '¿Cuántos leads tengo?' }),
        );

        assert.deepEqual(calls.app, [
            {
                path: 'entrante',
                body: {
                    user_id: 7,
                    message_id: 'MSG-1',
                    text: '¿Cuántos leads tengo?',
                    attachments: [],
                    chat: { type: 'self', id: CHAT, name: null },
                    sender: { name: null, is_owner: true, ids: [] },
                    owner: { name: null },
                    mentions: [],
                    quoted: null,
                },
            },
        ]);
        assert.deepEqual(texts(socket), ['Tienes *12 leads*.']);
        assert.ok(socket.sent.every((m) => m.jid === CHAT));
        // «⏳» mientras trabaja y se quita al terminar.
        assert.deepEqual(reactions(socket), ['⏳', '']);
        // Todo lo que envió Nexus queda registrado para no contestarse a sí mismo.
        assert.ok(socket.sent.every((_, i) => s.sent.has(`NEXUS-${i + 1}`)));
    });

    void it('manda los reportes PDF como documento', async () => {
        const pdf = Buffer.from('%PDF-1.7');
        const { handle } = handler({
            answer: {
                reply: 'Aquí está tu reporte.',
                documents: [
                    {
                        name: 'Retardos.pdf',
                        mime: 'application/pdf',
                        data: pdf.toString('base64'),
                    },
                ],
            },
        });
        const socket = fakeSocket();

        await handle(
            '7',
            session(),
            socket,
            incoming({ conversation: 'reporte' }),
        );

        const doc = socket.sent.find((m) => m.content.document);
        assert.ok(doc);
        assert.equal(doc.content.fileName, 'Retardos.pdf');
        assert.equal(doc.content.mimetype, 'application/pdf');
        assert.deepEqual(doc.content.document, pdf);
    });

    void it('descarga la nota de voz y la manda como audio', async () => {
        const { handle, calls } = handler({ buffer: Buffer.from('OggS-voz') });

        await handle(
            '7',
            session(),
            fakeSocket(),
            incoming({
                audioMessage: {
                    mimetype: 'audio/ogg; codecs=opus',
                    ptt: true,
                    fileLength: 8,
                },
            }),
        );

        assert.equal(calls.download, 1);
        assert.deepEqual(calls.app[0].body.attachments, [
            {
                kind: 'audio',
                mime: 'audio/ogg',
                name: 'nota-de-voz.ogg',
                data: Buffer.from('OggS-voz').toString('base64'),
            },
        ]);
        assert.equal(calls.app[0].body.text, '');
    });

    void it('no descarga archivos de más de 10 MB y lo avisa', async () => {
        const { handle, calls } = handler();
        const socket = fakeSocket();

        await handle(
            '7',
            session(),
            socket,
            incoming({
                documentMessage: {
                    mimetype: 'application/pdf',
                    fileName: 'enorme.pdf',
                    fileLength: 11 * 1024 * 1024,
                },
            }),
        );

        assert.equal(calls.download, 0);
        assert.equal(calls.app.length, 0);
        assert.deepEqual(texts(socket), [TEXTS.tooLarge]);
        assert.deepEqual(reactions(socket), ['⏳', '']);
    });

    void it('avisa cuando el archivo no se puede leer, sin llamar a Nexus', async () => {
        const { handle, calls } = handler();
        const socket = fakeSocket();

        await handle(
            '7',
            session(),
            socket,
            incoming({ videoMessage: { mimetype: 'video/mp4' } }),
        );

        assert.equal(calls.app.length, 0);
        assert.deepEqual(texts(socket), [TEXTS.unsupported]);
        assert.deepEqual(reactions(socket), []);
    });

    void it('ignora mensajes sin texto ni archivo (reacciones, avisos del sistema)', async () => {
        const { handle, calls } = handler();
        const socket = fakeSocket();

        await handle(
            '7',
            session(),
            socket,
            incoming({ reactionMessage: { text: '👍' } }),
        );

        assert.equal(calls.app.length, 0);
        assert.equal(socket.sent.length, 0);
    });

    void it('una respuesta vacía (mensaje repetido) no envía nada', async () => {
        const { handle } = handler({ answer: { reply: '', documents: [] } });
        const socket = fakeSocket();

        await handle(
            '7',
            session(),
            socket,
            incoming({ conversation: 'hola' }),
        );

        assert.deepEqual(texts(socket), []);
    });

    void it('si Nexus falla, responde con un aviso claro según el motivo', async () => {
        const cases = [
            [
                Object.assign(new Error('HTTP 429'), { status: 429, data: {} }),
                TEXTS.tooFast,
            ],
            [
                Object.assign(new Error('HTTP 422'), {
                    status: 422,
                    data: { reply: 'No pude leer el archivo.' },
                }),
                'No pude leer el archivo.',
            ],
            [new Error('fetch failed'), TEXTS.unavailable],
        ];

        for (const [error, expected] of cases) {
            const { handle } = handler({ error });
            const socket = fakeSocket();

            await handle(
                '7',
                session(),
                socket,
                incoming({ conversation: 'hola' }),
            );

            assert.deepEqual(texts(socket), [expected]);
            assert.deepEqual(reactions(socket), ['⏳', '']);
        }
    });
});

void describe('respuestas fuera del chat personal', () => {
    const GROUP = '120363000000000@g.us';
    const groupMessage = (message) => ({
        key: {
            id: 'G-1',
            fromMe: false,
            remoteJid: GROUP,
            participant: '5215550000000@s.whatsapp.net',
        },
        message,
    });
    const ctx = (extra = {}) => ({
        chat: { type: 'group', id: GROUP, name: 'Ventas' },
        sender: {
            name: 'Luis',
            is_owner: false,
            ids: ['5215550000000@s.whatsapp.net'],
        },
        owner: { name: 'Ángel Castañeda' },
        mentions: [],
        text: '¿qué dice la factura?',
        quoted: null,
        ...extra,
    });

    void it('responde como una persona (sin firma visible), cita el mensaje y manda el contexto del chat', async () => {
        const { handle, calls } = handler({
            answer: {
                reply: 'Dice 1,200 pesos.',
                documents: [],
                settings: { invocation_enabled: true },
            },
        });
        const socket = fakeSocket();
        const message = groupMessage({
            conversation: 'Nexus, ¿qué dice la factura?',
        });
        const s = { ...session(), settings: { invocation: true } };

        await handle('7', s, socket, message, ctx());

        const reply = socket.sent.find((m) => m.content.text !== undefined);
        // Solo una marca invisible al inicio: en WhatsApp se ve «Dice 1,200 pesos.».
        assert.equal(reply.content.text, '\u2063Dice 1,200 pesos.');
        assert.ok(!reply.content.text.includes('🤖'));
        assert.equal(reply.options.quoted, message);
        assert.deepEqual(calls.app[0].body.chat, {
            type: 'group',
            id: GROUP,
            name: 'Ventas',
        });
        assert.deepEqual(calls.app[0].body.sender, {
            name: 'Luis',
            is_owner: false,
            ids: ['5215550000000@s.whatsapp.net'],
        });
        assert.deepEqual(calls.app[0].body.owner, { name: 'Ángel Castañeda' });
        assert.equal(calls.app[0].body.quoted, null);
    });

    void it('descarga la foto o el documento del mensaje citado', async () => {
        const { handle, calls } = handler({ buffer: Buffer.from('JPEG') });
        const quotedImage = {
            imageMessage: {
                mimetype: 'image/jpeg',
                caption: 'factura',
                fileLength: 4,
            },
        };
        let downloaded = null;
        const handleWithSpy = createMessageHandler({
            callApp: async (path, body) => {
                calls.app.push({ path, body });

                return { reply: 'ok', documents: [] };
            },
            download: async (target) => {
                downloaded = target;

                return Buffer.from('JPEG');
            },
        });

        await handleWithSpy(
            '7',
            session(),
            fakeSocket(),
            groupMessage({ conversation: 'Nexus, ¿qué dice?' }),
            ctx({
                quoted: {
                    id: 'Q1',
                    participant: 'x@s.whatsapp.net',
                    message: quotedImage,
                    text: 'factura',
                    fromNexus: false,
                },
            }),
        );

        assert.equal(downloaded.key.id, 'Q1');
        assert.equal(downloaded.key.participant, 'x@s.whatsapp.net');
        assert.deepEqual(downloaded.message, quotedImage);
        assert.equal(calls.app[0].body.attachments[0].mime, 'image/jpeg');
        assert.deepEqual(calls.app[0].body.quoted, {
            text: 'factura',
            from_nexus: false,
        });
        void handle;
    });

    void it('«Nexus» a secas fuera del chat personal también llega a Nexus (para saludar)', async () => {
        const { handle, calls } = handler({
            answer: { reply: 'Hola 👋', documents: [] },
        });

        await handle(
            '7',
            session(),
            fakeSocket(),
            groupMessage({ conversation: 'Nexus' }),
            ctx({ text: '' }),
        );

        assert.equal(calls.app.length, 1);
        assert.equal(calls.app[0].body.text, '');
    });

    void it('actualiza el ajuste de la sesión con lo que responde Nexus', async () => {
        const { handle } = handler({
            answer: {
                reply: 'Desactivado',
                documents: [],
                settings: { invocation_enabled: false },
            },
        });
        const s = { ...session(), settings: { invocation: true } };

        await handle('7', s, fakeSocket(), {
            key: { id: 'S1', fromMe: true, remoteJid: CHAT },
            message: { conversation: 'desactivar chats' },
        });

        assert.equal(s.settings.invocation, false);
    });
});

void describe('reenvío de mensajes que otro teléfono no pudo descifrar', () => {
    void it('guarda el contenido de lo que envía Nexus para poder reenviarlo', async () => {
        const { handle } = handler({ answer: { reply: 'ok', documents: [] } });
        const s = session();
        let n = 0;
        const socket = {
            async sendMessage(jid, content) {
                n++;

                return content.text !== undefined
                    ? {
                          key: { id: 'RESPUESTA' },
                          message: { conversation: content.text },
                      }
                    : {
                          key: { id: `REACCION-${n}` },
                          message: { reactionMessage: content.react },
                      };
            },
        };

        await handle('7', s, socket, incoming({ conversation: 'hola' }));

        assert.deepEqual(s.sent.get('RESPUESTA'), { conversation: 'ok' });
        assert.equal(s.sent.get('desconocido'), undefined);
    });
});
