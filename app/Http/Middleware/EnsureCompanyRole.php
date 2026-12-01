<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // El soporte consulta cualquier área de la empresa elegida (solo lectura).
        if ($request->user()?->is_support) {
            return $next($request);
        }

        abort_unless(in_array($request->user()?->role?->name, $roles, true), 403);

        return $next($request);
    }
}
