<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * El usuario de soporte solo puede consultar. Se bloquea cualquier escritura,
 * excepto elegir empresa y cerrar sesión.
 */
class ReadOnlyForSupport
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->is_support && ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
            && ! $request->routeIs('soporte.*', 'logout')) {
            abort(403, 'El usuario de soporte solo puede consultar la información.');
        }

        return $next($request);
    }
}
