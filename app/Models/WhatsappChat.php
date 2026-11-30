<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Chat de WhatsApp (individual o grupo) donde se invocó a Nexus desde la cuenta de un usuario.
 *
 * @property int $id
 * @property int $user_id
 * @property string $jid
 * @property string $type
 * @property string|null $name
 * @property bool $authorized
 * @property CarbonInterface|null $authorized_at
 * @property list<string>|null $authorized_members
 * @property string|null $conversation_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WhatsappChat extends Model
{
    public const TABLE = 'whatsapp_chats';

    public const ID = 'id';

    /** Dueño de la cuenta de WhatsApp donde está vinculado Nexus. */
    public const USER_ID = 'user_id';

    /** Identificador del chat en WhatsApp. */
    public const JID = 'jid';

    public const TYPE = 'type';

    public const NAME = 'name';

    /** El dueño autorizó a este chat a consultar datos de la empresa y pedir reportes. */
    public const AUTHORIZED = 'authorized';

    public const AUTHORIZED_AT = 'authorized_at';

    /** Personas del chat (identificadores de WhatsApp) con acceso a los datos. */
    public const AUTHORIZED_MEMBERS = 'authorized_members';

    /** Conversación de Nexus donde se guarda lo que se habla en este chat. */
    public const CONVERSATION_ID = 'conversation_id';

    public const CREATED_AT = 'created_at';

    public const UPDATED_AT = 'updated_at';

    public const TYPE_DIRECT = 'direct';

    public const TYPE_GROUP = 'group';

    protected $table = self::TABLE;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    /**
     * ¿Esta persona del chat tiene acceso a los datos?
     *
     * @param  list<string>  $ids  Identificadores de quien escribe (número y LID).
     */
    public function hasAuthorizedMember(array $ids): bool
    {
        $members = $this->authorized_members ?? [];

        return $ids !== [] && array_intersect($ids, $members) !== [];
    }

    /**
     * @param  list<string>  $ids
     */
    public function authorizeMembers(array $ids): void
    {
        $this->authorized_members = array_values(array_unique([...($this->authorized_members ?? []), ...$ids]));
    }

    /**
     * @param  list<string>  $ids
     */
    public function revokeMembers(array $ids): void
    {
        $remaining = array_values(array_diff($this->authorized_members ?? [], $ids));
        $this->authorized_members = $remaining === [] ? null : $remaining;
    }

    protected function casts(): array
    {
        return [
            'authorized' => 'boolean',
            'authorized_at' => 'datetime',
            'authorized_members' => 'array',
        ];
    }
}
