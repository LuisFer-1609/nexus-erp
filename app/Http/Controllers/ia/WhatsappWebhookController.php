<?php

namespace App\Http\Controllers\ia;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WhatsappLink;
use App\Services\WhatsApp\WhatsappAssistant;
use App\Services\WhatsApp\WhatsappBridge;
use App\Services\WhatsApp\WhatsappIncoming;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/**
 * Llamadas internas del puente de WhatsApp: los mensajes en los que invocan a Nexus,
 * los cambios de estado del vínculo y los ajustes de cada cuenta.
 */
class WhatsappWebhookController extends Controller
{
    /** Texto máximo que se le pasa a Nexus desde un mensaje de WhatsApp. */
    private const MAX_TEXT = 4000;

    public function incoming(Request $request, WhatsappAssistant $assistant): JsonResponse
    {
        // Las consultas con reportes pueden tardar más que el límite por defecto de PHP.
        set_time_limit(170);

        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'message_id' => ['nullable', 'string', 'max:128'],
            'text' => ['nullable', 'string'],
            'attachments' => ['sometimes', 'array', 'max:3'],
            'attachments.*.mime' => ['required', 'string', Rule::in(WhatsappAssistant::MIMES)],
            'attachments.*.name' => ['nullable', 'string', 'max:200'],
            'attachments.*.data' => ['required', 'string'],
            'chat' => ['sometimes', 'array'],
            'chat.type' => ['sometimes', 'string', Rule::in([WhatsappIncoming::CHAT_SELF, WhatsappIncoming::CHAT_DIRECT, WhatsappIncoming::CHAT_GROUP])],
            'chat.id' => ['nullable', 'string', 'max:120'],
            'chat.name' => ['nullable', 'string', 'max:200'],
            'sender' => ['sometimes', 'array'],
            'sender.name' => ['nullable', 'string', 'max:120'],
            'sender.is_owner' => ['sometimes', 'boolean'],
            'sender.ids' => ['sometimes', 'array', 'max:4'],
            'sender.ids.*' => ['string', 'max:120'],
            'owner' => ['sometimes', 'array'],
            'owner.name' => ['nullable', 'string', 'max:120'],
            'mentions' => ['sometimes', 'array', 'max:20'],
            'mentions.*' => ['string', 'max:120'],
            'quoted' => ['sometimes', 'nullable', 'array'],
            'quoted.text' => ['nullable', 'string'],
            'quoted.from_nexus' => ['sometimes', 'boolean'],
        ]);

        $chatType = (string) ($data['chat']['type'] ?? WhatsappIncoming::CHAT_SELF);
        $chatId = trim((string) ($data['chat']['id'] ?? ''));

        if ($chatType !== WhatsappIncoming::CHAT_SELF && $chatId === '') {
            return response()->json(['message' => 'Falta el identificador del chat.'], 422);
        }

        $owner = User::query()->find($data['user_id']);
        if (! $owner instanceof User) {
            return response()->json(['reply' => 'Tu usuario ya no existe en Nexus. Vuelve a vincular tu WhatsApp.'], 404);
        }

        // El mismo mensaje no se atiende dos veces (reintentos del puente o eventos repetidos).
        $messageId = (string) ($data['message_id'] ?? '');
        if ($messageId !== '' && ! Cache::add("whatsapp:msg:{$owner->id}:{$messageId}", true, now()->addMinutes(30))) {
            return response()->json(['reply' => '', 'documents' => []]);
        }

        $files = [];
        foreach ($data['attachments'] ?? [] as $attachment) {
            $bytes = base64_decode((string) $attachment['data'], true);

            if ($bytes === false || $bytes === '') {
                return response()->json(['reply' => 'No pude leer el archivo que enviaste. Intenta mandarlo de nuevo.'], 422);
            }

            if (strlen($bytes) > WhatsappAssistant::MAX_FILE_BYTES) {
                return response()->json(['reply' => 'Ese archivo pesa más de 10 MB y no lo puedo procesar. Prueba con uno más ligero.'], 422);
            }

            $files[] = [
                'mime' => (string) $attachment['mime'],
                'name' => (string) ($attachment['name'] ?? 'archivo'),
                'bytes' => $bytes,
            ];
        }

        $isSelf = $chatType === WhatsappIncoming::CHAT_SELF;
        $quoted = trim((string) ($data['quoted']['text'] ?? ''));

        $incoming = new WhatsappIncoming(
            text: mb_substr(trim((string) ($data['text'] ?? '')), 0, self::MAX_TEXT),
            files: $files,
            chatType: $chatType,
            chatId: $isSelf ? null : $chatId,
            chatName: $data['chat']['name'] ?? null,
            senderName: $data['sender']['name'] ?? null,
            // En el chat personal siempre escribe el dueño.
            senderIsOwner: $isSelf || (bool) ($data['sender']['is_owner'] ?? false),
            quotedText: $quoted === '' ? null : mb_substr($quoted, 0, self::MAX_TEXT),
            quotedFromNexus: (bool) ($data['quoted']['from_nexus'] ?? false),
            senderIds: $this->jids($data['sender']['ids'] ?? []),
            ownerName: $data['owner']['name'] ?? null,
            mentions: $this->jids($data['mentions'] ?? []),
        );

        if ($isSelf && ! $incoming->hasContent()) {
            return response()->json(['reply' => '', 'documents' => []]);
        }

        return response()->json($assistant->handle($owner, $incoming));
    }

    public function event(Request $request, WhatsappBridge $bridge): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'status' => ['required', 'string', Rule::in([
                WhatsappLink::STATUS_DISCONNECTED,
                WhatsappLink::STATUS_CONNECTING,
                WhatsappLink::STATUS_QR,
                WhatsappLink::STATUS_CONNECTED,
            ])],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);

        if (! User::query()->whereKey($data['user_id'])->exists()) {
            return response()->json(['message' => 'Usuario no encontrado.'], 404);
        }

        $bridge->mirror((int) $data['user_id'], [
            'status' => (string) $data['status'],
            'qr' => null,
            'phone' => $data['phone'] ?? null,
        ]);

        return response()->json(['ok' => true]);
    }

    /**
     * @param  array<int, mixed>  $values
     * @return list<string>
     */
    private function jids(array $values): array
    {
        $jids = [];

        foreach ($values as $value) {
            $jid = strtolower(trim((string) $value));

            if ($jid !== '' && str_contains($jid, '@')) {
                $jids[] = $jid;
            }
        }

        return array_values(array_unique($jids));
    }

    /**
     * El puente consulta al conectarse si Nexus puede responder en otros chats de esa cuenta.
     */
    public function settings(Request $request): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer']]);

        $owner = User::query()->find($data['user_id']);
        $enabled = $owner instanceof User && $owner->hasCompanyAccess() && WhatsappLink::query()
            ->where(WhatsappLink::USER_ID, $owner->id)
            ->value(WhatsappLink::INVOCATION_ENABLED);

        return response()->json(['invocation_enabled' => (bool) $enabled]);
    }
}
