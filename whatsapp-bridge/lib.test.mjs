import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    MAX_MEDIA_BYTES,
    bareJid,
    cleanMime,
    createSentTracker,
    hasUnsupportedMedia,
    isSelfChat,
    mediaOf,
    ownJids,
    textOf,
} from './lib.mjs';

const me = { id: '5218711234567:12@s.whatsapp.net', lid: '98765432100:12@lid' };

void describe('identificación del chat «Mensaje para mí»', () => {
    void it('normaliza el jid quitando el número de dispositivo', () => {
        assert.equal(
            bareJid('5218711234567:12@s.whatsapp.net'),
            '5218711234567@s.whatsapp.net',
        );
        assert.deepEqual(ownJids(me), [
            '5218711234567@s.whatsapp.net',
            '98765432100@lid',
        ]);
    });

    void it('acepta lo que el usuario se escribe a sí mismo (por número o por LID)', () => {
        const own = ownJids(me);

        assert.equal(
            isSelfChat(
                { fromMe: true, remoteJid: '5218711234567@s.whatsapp.net' },
                own,
            ),
            true,
        );
        assert.equal(
            isSelfChat({ fromMe: true, remoteJid: '98765432100@lid' }, own),
            true,
        );
        assert.equal(
            isSelfChat(
                {
                    fromMe: true,
                    remoteJid: '11111@lid',
                    remoteJidAlt: '5218711234567@s.whatsapp.net',
                },
                own,
            ),
            true,
        );
    });

    void it('nunca atiende chats con otras personas ni mensajes recibidos', () => {
        const own = ownJids(me);

        // El usuario le escribe a otra persona.
        assert.equal(
            isSelfChat(
                { fromMe: true, remoteJid: '5215550000000@s.whatsapp.net' },
                own,
            ),
            false,
        );
        // Otra persona le escribe al usuario.
        assert.equal(
            isSelfChat(
                { fromMe: false, remoteJid: '5218711234567@s.whatsapp.net' },
                own,
            ),
            false,
        );
        // Grupos.
        assert.equal(
            isSelfChat({ fromMe: true, remoteJid: '120363000000@g.us' }, own),
            false,
        );
        // Sin usuario conocido todavía.
        assert.equal(
            isSelfChat(
                { fromMe: true, remoteJid: '5218711234567@s.whatsapp.net' },
                [],
            ),
            false,
        );
    });
});

void describe('contenido del mensaje', () => {
    void it('lee el texto de mensajes normales, extendidos, pies de foto y envueltos', () => {
        assert.equal(textOf({ conversation: ' hola Nexus ' }), 'hola Nexus');
        assert.equal(
            textOf({ extendedTextMessage: { text: 'con enlace' } }),
            'con enlace',
        );
        assert.equal(
            textOf({ imageMessage: { caption: '¿qué dice?' } }),
            '¿qué dice?',
        );
        assert.equal(
            textOf({
                ephemeralMessage: { message: { conversation: 'efímero' } },
            }),
            'efímero',
        );
        assert.equal(textOf({ reactionMessage: { text: '👍' } }), '');
        assert.equal(textOf(null), '');
    });

    void it('reconoce fotos, PDF y notas de voz', () => {
        assert.equal(cleanMime('audio/ogg; codecs=opus'), 'audio/ogg');

        assert.deepEqual(
            mediaOf({
                imageMessage: { mimetype: 'image/jpeg', fileLength: 1200 },
            }),
            {
                kind: 'image',
                mime: 'image/jpeg',
                name: 'foto.jpg',
                size: 1200,
            },
        );
        assert.equal(
            mediaOf({
                documentMessage: {
                    mimetype: 'application/pdf',
                    fileName: 'nomina.pdf',
                },
            }).name,
            'nomina.pdf',
        );
        assert.equal(
            mediaOf({
                documentWithCaptionMessage: {
                    message: {
                        documentMessage: {
                            mimetype: 'application/pdf',
                            caption: 'revisa',
                        },
                    },
                },
            }).kind,
            'document',
        );
        assert.equal(
            mediaOf({
                audioMessage: { mimetype: 'audio/ogg; codecs=opus', ptt: true },
            }).mime,
            'audio/ogg',
        );
        assert.equal(mediaOf({ conversation: 'solo texto' }), null);
    });

    void it('detecta archivos que Nexus no puede abrir', () => {
        assert.equal(
            hasUnsupportedMedia({ videoMessage: { mimetype: 'video/mp4' } }),
            true,
        );
        assert.equal(hasUnsupportedMedia({ stickerMessage: {} }), true);
        assert.equal(
            hasUnsupportedMedia({
                documentMessage: {
                    mimetype: 'application/zip',
                    fileName: 'x.zip',
                },
            }),
            true,
        );
        assert.equal(
            hasUnsupportedMedia({ imageMessage: { mimetype: 'image/png' } }),
            false,
        );
        assert.equal(hasUnsupportedMedia({ conversation: 'hola' }), false);
    });

    void it('el límite de archivo es de 10 MB', () => {
        assert.equal(MAX_MEDIA_BYTES, 10 * 1024 * 1024);
    });
});

void describe('mensajes enviados por Nexus', () => {
    void it('recuerda lo que envió para no contestarse a sí mismo, con un límite', () => {
        const sent = createSentTracker(3);

        sent.add('a');
        sent.add('b');
        sent.add(undefined);
        assert.equal(sent.has('a'), true);
        assert.equal(sent.size, 2);

        sent.add('c');
        sent.add('d');
        assert.equal(sent.size, 3);
        assert.equal(sent.has('a'), false);
        assert.equal(sent.has('d'), true);
    });
});
