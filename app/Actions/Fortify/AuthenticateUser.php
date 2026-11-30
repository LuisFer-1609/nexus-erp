<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Support\Rfc;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthenticateUser
{
    /**
     * Valida RFC, correo y contraseña. Cualquier fallo devuelve null para que
     * Fortify responda con el mismo error genérico y no revele cuál dato falló.
     */
    public function __invoke(Request $request): ?User
    {
        $user = User::query()->where('email', $request->input('email'))->first();

        if (! $user?->password_set_at || ! Hash::check((string) $request->input('password'), $user->password)) {
            return null;
        }

        return $this->matchesCompany($user, Rfc::normalize($request->input('rfc'))) ? $user : null;
    }

    /**
     * El administrador de la plataforma no pertenece a ninguna empresa y entra
     * sin RFC. El resto debe indicar el RFC de su empresa activa.
     */
    private function matchesCompany(User $user, string $rfc): bool
    {
        if ($user->is_platform_admin || $user->is_support) {
            return $rfc === '';
        }

        $company = $user->company;

        return $rfc !== ''
            && $company !== null
            && $company->is_active
            && Rfc::normalize($company->rfc) === $rfc;
    }
}
