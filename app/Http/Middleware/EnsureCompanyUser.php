<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // El soporte primero elige la empresa que va a consultar.
        if ($user?->is_support && ! $user->hasCompanyAccess()) {
            return redirect()->route('soporte.index');
        }

        abort_unless($user?->hasCompanyAccess(), 403);

        return $next($request);
    }
}
