<?php

namespace App\Services\WhatsApp;

/**
 * Un mensaje que le llega a Nexus por WhatsApp: dónde se escribió, quién lo escribió
 * y qué contiene. El puente ya quitó la palabra «Nexus» con la que se invocó.
 */
final class WhatsappIncoming
{
    public const CHAT_SELF = 'self';

    public const CHAT_DIRECT = 'direct';

    public const CHAT_GROUP = 'group';

    /**
     * @param  list<array{mime: string, name: string, bytes: string}>  $files
     * @param  list<string>  $senderIds  Identificadores de WhatsApp de quien escribe (número y LID).
     * @param  string|null  $ownerName  Nombre de perfil de WhatsApp del dueño de la cuenta.
     * @param  list<string>  $mentions  Personas mencionadas con @ en el mensaje.
     */
    public function __construct(
        public readonly string $text,
        public readonly array $files = [],
        public readonly string $chatType = self::CHAT_SELF,
        public readonly ?string $chatId = null,
        public readonly ?string $chatName = null,
        public readonly ?string $senderName = null,
        public readonly bool $senderIsOwner = true,
        public readonly ?string $quotedText = null,
        public readonly bool $quotedFromNexus = false,
        public readonly array $senderIds = [],
        public readonly ?string $ownerName = null,
        public readonly array $mentions = [],
    ) {}

    /** El chat «Mensaje para mí» del dueño. */
    public function isSelf(): bool
    {
        return $this->chatType === self::CHAT_SELF;
    }

    public function isGroup(): bool
    {
        return $this->chatType === self::CHAT_GROUP;
    }

    public function hasContent(): bool
    {
        return $this->text !== '' || $this->files !== [] || ($this->quotedText ?? '') !== '';
    }

    /** Nombre de quien escribe, para el historial y el trato con la persona. */
    public function speaker(string $fallbackOwnerName): string
    {
        if ($this->senderIsOwner) {
            return $this->ownerDisplayName($fallbackOwnerName);
        }

        $name = trim((string) $this->senderName);

        return $name !== '' ? $name : 'Un contacto';
    }

    /** Nombre con el que se reconoce al dueño: el de su perfil de WhatsApp si se conoce. */
    public function ownerDisplayName(string $fallback): string
    {
        $name = trim((string) $this->ownerName);

        return $name !== '' ? $name : $fallback;
    }
}
