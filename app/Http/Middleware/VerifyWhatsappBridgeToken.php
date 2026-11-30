<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Solo el puente de WhatsApp (whatsapp-bridge/) puede llamar a estas rutas: debe
 * enviar el mismo WHATSAPP_BRIDGE_TOKEN que tiene Nexus en su .env.
 */
class VerifyWhatsappBridgeToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('nexus_ai.whatsapp.token');
        $given = (string) $request->header('x-bridge-token', '');

        if ($expected === '' || ! hash_equals($expected, $given)) {
            return response()->json(['message' => 'No autorizado.'], 401);
        }

        return $next($request);
    }
}
