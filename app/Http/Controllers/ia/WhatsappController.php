<?php

namespace App\Http\Controllers\ia;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WhatsappChat;
use App\Models\WhatsappLink;
use App\Services\WhatsApp\WhatsappBridge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

/**
 * Vínculo del WhatsApp de cada usuario por QR. Cada usuario solo puede ver y
 * administrar SU propia sesión.
 */
class WhatsappController extends Controller
{
    public function index(Request $request, WhatsappBridge $bridge): Response
    {
        $stored = $bridge->stored($this->userId($request));

        return Inertia::render('ia/WhatsApp', [
            'configured' => $bridge->isConfigured(),
            'link' => [
                'status' => $stored->status ?? 'disconnected',
                'phone' => $stored?->phone,
                'connectedAt' => $stored?->connected_at?->toIso8601String(),
            ],
            'invocationEnabled' => (bool) $stored?->invocation_enabled,
            'authorizedChats' => $this->authorizedChats($this->userId($request)),
        ]);
    }

    /**
     * Solo el dueño de la cuenta decide si Nexus responde en sus otros chats y grupos.
     */
    public function updateSettings(Request $request, WhatsappBridge $bridge): JsonResponse
    {
        $data = $request->validate(['invocation_enabled' => ['required', 'boolean']]);
        $userId = $this->userId($request);

        $link = WhatsappLink::query()->firstOrNew([WhatsappLink::USER_ID => $userId]);
        $link->invocation_enabled = (bool) $data['invocation_enabled'];
        $link->status ??= WhatsappLink::STATUS_DISCONNECTED;
        $link->save();

        $bridge->pushSettings($userId, $link->invocation_enabled);

        return response()->json(['invocationEnabled' => $link->invocation_enabled]);
    }

    /**
     * Quita a un chat el acceso a los datos de la empresa. Solo sobre los chats propios.
     */
    public function revoke(Request $request, int $chat): JsonResponse
    {
        $userId = $this->userId($request);

        $record = WhatsappChat::query()
            ->whereKey($chat)
            ->where(WhatsappChat::USER_ID, $userId)
            ->first();
        abort_if($record === null, 404);

        $record->authorized = false;
        $record->authorized_at = null;
        $record->authorized_members = null;
        $record->save();

        return response()->json(['authorizedChats' => $this->authorizedChats($userId)]);
    }

    /**
     * @return list<array{id: int, name: string|null, type: string, everyone: bool, people: int, authorizedAt: string|null}>
     */
    private function authorizedChats(int $userId): array
    {
        $chats = [];

        $records = WhatsappChat::query()
            ->where(WhatsappChat::USER_ID, $userId)
            ->where(fn ($query) => $query->where(WhatsappChat::AUTHORIZED, true)->orWhereNotNull(WhatsappChat::AUTHORIZED_MEMBERS))
            ->orderByDesc(WhatsappChat::UPDATED_AT)
            ->get();

        foreach ($records as $chat) {
            $chats[] = [
                'id' => $chat->id,
                'name' => $chat->name,
                'type' => $chat->type,
                'everyone' => $chat->authorized,
                'people' => count($chat->authorized_members ?? []),
                'authorizedAt' => $chat->authorized_at?->toIso8601String(),
            ];
        }

        return $chats;
    }

    public function start(Request $request, WhatsappBridge $bridge): JsonResponse
    {
        return $this->respond(fn (): array => $bridge->start($this->userId($request)));
    }

    public function status(Request $request, WhatsappBridge $bridge): JsonResponse
    {
        return $this->respond(fn (): array => $bridge->status($this->userId($request)));
    }

    public function destroy(Request $request, WhatsappBridge $bridge): JsonResponse
    {
        $userId = $this->userId($request);

        return $this->respond(function () use ($bridge, $userId): array {
            $bridge->disconnect($userId);

            return ['status' => 'disconnected', 'qr' => null, 'phone' => null];
        });
    }

    /**
     * @param  callable(): array<string, mixed>  $action
     */
    private function respond(callable $action): JsonResponse
    {
        try {
            return response()->json($action());
        } catch (RuntimeException $e) {
            Log::warning('Puente de WhatsApp: '.$e->getMessage());

            return response()->json([
                'message' => 'El servicio de WhatsApp no está disponible. Pide que lo inicien con «npm run whatsapp».',
            ], 503);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'No se pudo completar la acción de WhatsApp. Intenta de nuevo.'], 502);
        }
    }

    private function userId(Request $request): int
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user->id;
    }
}
