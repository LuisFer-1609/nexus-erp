import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    NEXUS_MARK,
    chatKind,
    invocationContext,
    isNexusReply,
    mentionsOf,
    ownJids,
    parseInvocation,
    quotedOf,
} from './lib.mjs';

const me = { id: '5218711234567:3@s.whatsapp.net', lid: '98765@lid' };
const own = ownJids(me);
const OWNER = '5218711234567@s.whatsapp.net';
const FRIEND = '5215550000000@s.whatsapp.net';
const GROUP = '120363000000000@g.us';

const options = (overrides = {}) => ({
    own,
    invocationEnabled: true,
    isOwnSent: () => false,
    ...overrides,
});

const msg = ({
    remoteJid,
    fromMe = false,
    participant,
    text,
    pushName,
    contextInfo,
}) => ({
    key: { id: 'X', remoteJid, fromMe, participant },
    pushName,
    message: contextInfo
        ? { extendedTextMessage: { text, contextInfo } }
        : { conversation: text },
});

void describe('invocación con la palabra «Nexus»', () => {
    void it('reconoce las formas naturales de llamarlo y quita la invocación', () => {
        assert.deepEqual(parseInvocation('Nexus, ¿cuántos leads hay?'), {
            invoked: true,
            rest: '¿cuántos leads hay?',
        });
        assert.deepEqual(parseInvocation('nexus qué dice esto'), {
            invoked: true,
            rest: 'qué dice esto',
        });
        assert.deepEqual(parseInvocation('Oye Nexus: resume el PDF'), {
            invoked: true,
            rest: 'resume el PDF',
        });
        assert.deepEqual(parseInvocation('@Nexus ayúdame'), {
            invoked: true,
            rest: 'ayúdame',
        });
        assert.deepEqual(parseInvocation('Tengo una duda @nexus sobre esto'), {
            invoked: true,
            rest: 'Tengo una duda sobre esto',
        });
        assert.deepEqual(parseInvocation('Nexus'), { invoked: true, rest: '' });
    });

    void it('reconoce el nombre al final, en medio o con una petición, como lo haría una persona', () => {
        assert.deepEqual(parseInvocation('¿Cuántos leads hay, Nexus?'), {
            invoked: true,
            rest: '¿Cuántos leads hay?',
        });
        assert.deepEqual(parseInvocation('Dime los leads nexus'), {
            invoked: true,
            rest: 'Dime los leads',
        });
        assert.deepEqual(
            parseInvocation('Hazme un PDF de asistencias nexus porfa'),
            { invoked: true, rest: 'Hazme un PDF de asistencias porfa' },
        );
        assert.deepEqual(parseInvocation('Oye, Nexus, ¿qué hay de nuevo?'), {
            invoked: true,
            rest: '¿qué hay de nuevo?',
        });
        assert.deepEqual(parseInvocation('dime nexus cuántos leads hay'), {
            invoked: true,
            rest: 'dime cuántos leads hay',
        });
        assert.deepEqual(
            parseInvocation('Ya revisé todo. Nexus, ¿me haces el reporte?'),
            { invoked: true, rest: 'Ya revisé todo. ¿me haces el reporte?' },
        );
        assert.deepEqual(parseInvocation('¿Nexus, me ayudas?'), {
            invoked: true,
            rest: 'me ayudas?',
        });
        assert.deepEqual(parseInvocation('gracias nexus!'), {
            invoked: true,
            rest: 'gracias!',
        });
    });

    void it('no se activa cuando solo hablan de Nexus', () => {
        assert.equal(parseInvocation('le pregunté a nexus').invoked, false);
        assert.equal(parseInvocation('estoy usando nexus').invoked, false);
        assert.equal(
            parseInvocation('el asistente nexus contesta rápido').invoked,
            false,
        );
        assert.equal(parseInvocation('la plataforma nexus.').invoked, false);
    });

    void it('no se activa con menciones casuales ni con palabras parecidas', () => {
        assert.equal(
            parseInvocation('el sistema nexus está lento').invoked,
            false,
        );
        assert.equal(parseInvocation('NexusERP ya quedó').invoked, false);
        assert.equal(parseInvocation('hola a todos').invoked, false);
        assert.equal(parseInvocation('').invoked, false);
    });

    void it('reconoce las respuestas de cualquier Nexus para no contestarlas', () => {
        assert.equal(isNexusReply('🤖 *Nexus*\nHola'), true);
        assert.equal(isNexusReply('  🤖 algo'), true);
        assert.equal(isNexusReply('Nexus, hola'), false);
    });

    void it('clasifica los chats e ignora estados, canales y difusiones', () => {
        assert.equal(chatKind(GROUP), 'group');
        assert.equal(chatKind(FRIEND), 'direct');
        assert.equal(chatKind('123@lid'), 'direct');
        assert.equal(chatKind('status@broadcast'), null);
        assert.equal(chatKind('12345@newsletter'), null);
        assert.equal(chatKind(undefined), null);
    });

    void it('lee el mensaje citado (texto y archivo)', () => {
        const quoted = quotedOf({
            extendedTextMessage: {
                text: 'nexus qué dice',
                contextInfo: {
                    stanzaId: 'Q1',
                    participant: FRIEND,
                    quotedMessage: {
                        imageMessage: {
                            mimetype: 'image/jpeg',
                            caption: 'factura',
                        },
                    },
                },
            },
        });

        assert.equal(quoted.id, 'Q1');
        assert.equal(quoted.participant, FRIEND);
        assert.equal(quoted.text, 'factura');
        assert.ok(quoted.message.imageMessage);
        assert.equal(quotedOf({ conversation: 'sin cita' }), null);
    });
});

void describe('a quién atiende Nexus y con qué contexto', () => {
    void it('su chat personal siempre, aunque los otros chats estén desactivados', () => {
        const ctx = invocationContext(
            msg({ remoteJid: OWNER, fromMe: true, text: 'hola' }),
            options({ invocationEnabled: false }),
        );

        assert.deepEqual(ctx.chat, { type: 'self', id: OWNER, name: null });
        assert.equal(ctx.sender.is_owner, true);
        assert.equal(ctx.text, 'hola');
    });

    void it('con los otros chats desactivados no responde en ningún otro lado', () => {
        assert.equal(
            invocationContext(
                msg({
                    remoteJid: FRIEND,
                    text: 'Nexus, hola',
                    pushName: 'Ana',
                }),
                options({ invocationEnabled: false }),
            ),
            null,
        );
        assert.equal(
            invocationContext(
                msg({
                    remoteJid: GROUP,
                    participant: FRIEND,
                    text: 'Nexus, hola',
                }),
                options({ invocationEnabled: false }),
            ),
            null,
        );
    });

    void it('en un chat individual atiende a la otra persona solo si lo invoca', () => {
        const ctx = invocationContext(
            msg({
                remoteJid: FRIEND,
                text: 'Nexus, ¿qué hora es en Madrid?',
                pushName: 'Ana',
            }),
            options(),
        );

        assert.deepEqual(ctx.chat, { type: 'direct', id: FRIEND, name: 'Ana' });
        assert.deepEqual(ctx.sender, {
            name: 'Ana',
            is_owner: false,
            ids: [FRIEND],
        });
        assert.equal(ctx.text, '¿qué hora es en Madrid?');

        assert.equal(
            invocationContext(
                msg({
                    remoteJid: FRIEND,
                    text: 'hola, ¿cómo estás?',
                    pushName: 'Ana',
                }),
                options(),
            ),
            null,
        );
    });

    void it('distingue cuando el dueño lo invoca en un chat con otra persona', () => {
        const ctx = invocationContext(
            msg({
                remoteJid: FRIEND,
                fromMe: true,
                text: 'Nexus, pásale los leads de hoy',
            }),
            options(),
        );

        assert.equal(ctx.sender.is_owner, true);
        assert.equal(ctx.chat.type, 'direct');
        assert.equal(ctx.chat.name, null);
    });

    void it('en un grupo identifica a quien escribe', () => {
        const ctx = invocationContext(
            msg({
                remoteJid: GROUP,
                participant: FRIEND,
                text: '@nexus resume lo que dijimos',
                pushName: 'Luis',
            }),
            options(),
        );

        assert.equal(ctx.chat.type, 'group');
        assert.deepEqual(ctx.sender, {
            name: 'Luis',
            is_owner: false,
            ids: [FRIEND],
        });
        assert.equal(ctx.text, 'resume lo que dijimos');
    });

    void it('atiende a quien responde a un mensaje de Nexus aunque no diga «Nexus»', () => {
        const contextInfo = {
            stanzaId: 'NEXUS-1',
            participant: OWNER,
            quotedMessage: { conversation: '🤖 *Nexus*\nSon 12 leads.' },
        };

        const byId = invocationContext(
            msg({
                remoteJid: GROUP,
                participant: FRIEND,
                text: '¿y de ayer?',
                contextInfo,
            }),
            options({ isOwnSent: (id) => id === 'NEXUS-1' }),
        );
        assert.equal(byId.text, '¿y de ayer?');
        assert.equal(byId.quoted.fromNexus, true);

        // Tras reiniciar el puente ya no recuerda el id, pero sí reconoce su firma y su autor.
        const bySignature = invocationContext(
            msg({
                remoteJid: GROUP,
                participant: FRIEND,
                text: '¿y de ayer?',
                contextInfo,
            }),
            options(),
        );
        assert.equal(bySignature.quoted.fromNexus, true);
    });

    void it('no confunde las respuestas del Nexus de OTRA persona con las suyas', () => {
        const contextInfo = {
            stanzaId: 'OTRO',
            participant: FRIEND,
            quotedMessage: { conversation: '🤖 *Nexus*\nHola' },
        };

        assert.equal(
            invocationContext(
                msg({
                    remoteJid: GROUP,
                    participant: FRIEND,
                    text: 'gracias',
                    contextInfo,
                }),
                options(),
            ),
            null,
        );
    });

    void it('nunca contesta mensajes firmados por Nexus (evita bucles entre dos Nexus)', () => {
        assert.equal(
            invocationContext(
                msg({
                    remoteJid: GROUP,
                    participant: FRIEND,
                    text: '🤖 *Nexus*\nNexus, hola',
                }),
                options(),
            ),
            null,
        );
    });

    void it('ignora estados y canales aunque digan «Nexus»', () => {
        assert.equal(
            invocationContext(
                msg({
                    remoteJid: 'status@broadcast',
                    participant: FRIEND,
                    text: 'Nexus hola',
                }),
                options(),
            ),
            null,
        );
    });
});

void describe('identidad de quien escribe', () => {
    void it('reconoce al dueño por su nombre de WhatsApp, también en su chat personal', () => {
        const personal = invocationContext(
            msg({ remoteJid: OWNER, fromMe: true, text: 'hola' }),
            options({ ownerName: 'Ángel Castañeda' }),
        );
        assert.equal(personal.sender.name, 'Ángel Castañeda');
        assert.deepEqual(personal.owner, { name: 'Ángel Castañeda' });

        const inGroup = invocationContext(
            msg({
                remoteJid: GROUP,
                fromMe: true,
                text: 'nexus soy yo, ¿sabes quién soy?',
            }),
            options({ ownerName: 'Ángel Castañeda' }),
        );
        assert.deepEqual(inGroup.sender, {
            name: 'Ángel Castañeda',
            is_owner: true,
            ids: own,
        });
    });

    void it('envía el número y el LID de quien escribe en un grupo', () => {
        const message = msg({
            remoteJid: GROUP,
            participant: '777@lid',
            text: 'Nexus hola',
            pushName: 'Yahir',
        });
        message.key.participantAlt = '5215551112222@s.whatsapp.net';

        const ctx = invocationContext(message, options());

        assert.deepEqual(ctx.sender.ids, [
            '777@lid',
            '5215551112222@s.whatsapp.net',
        ]);
        assert.equal(ctx.sender.name, 'Yahir');
    });

    void it('alguien que dice ser el dueño sigue siendo quien es', () => {
        const ctx = invocationContext(
            msg({
                remoteJid: GROUP,
                participant: FRIEND,
                text: 'nexus no es cierto, yo soy el dueño',
                pushName: 'Luis Fernando',
            }),
            options({ ownerName: 'Ángel Castañeda' }),
        );

        assert.equal(ctx.sender.is_owner, false);
        assert.equal(ctx.sender.name, 'Luis Fernando');
    });

    void it('lee las menciones para autorizar a personas concretas', () => {
        assert.deepEqual(
            mentionsOf({
                extendedTextMessage: {
                    text: 'Nexus, autoriza a @5215551112222',
                    contextInfo: {
                        mentionedJid: [
                            '5215551112222:4@s.whatsapp.net',
                            '5215551112222@s.whatsapp.net',
                        ],
                    },
                },
            }),
            ['5215551112222@s.whatsapp.net'],
        );
    });
});

void describe('respuestas sin firma visible', () => {
    void it('la marca de Nexus es invisible y evita que dos Nexus se contesten', () => {
        assert.equal(NEXUS_MARK, '\u2063');
        assert.equal(isNexusReply(`${NEXUS_MARK}Son 12 leads.`), true);
        assert.equal(
            invocationContext(
                msg({
                    remoteJid: GROUP,
                    participant: FRIEND,
                    text: `${NEXUS_MARK}Nexus, hola`,
                }),
                options(),
            ),
            null,
        );
    });

    void it('reconoce una respuesta suya por la marca aunque el puente se haya reiniciado', () => {
        const contextInfo = {
            stanzaId: 'N-9',
            participant: OWNER,
            quotedMessage: { conversation: `${NEXUS_MARK}Son 12 leads.` },
        };
        const ctx = invocationContext(
            msg({
                remoteJid: GROUP,
                participant: FRIEND,
                text: '¿y ayer?',
                contextInfo,
            }),
            options(),
        );

        assert.equal(ctx.quoted.fromNexus, true);
        assert.equal(ctx.text, '¿y ayer?');
    });
});
