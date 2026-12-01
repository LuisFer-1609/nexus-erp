<?php

namespace App\Support;

use App\Models\Nexus\Company;
use App\Models\User;

/**
 * Empresa con la que trabaja cada petición. Para un usuario de empresa es la suya;
 * para el usuario de soporte es la que eligió en pantalla (solo lectura).
 */
final class ActiveCompany
{
    public const SESSION_KEY = 'soporte.empresa_id';

    public static function of(?User $user): ?int
    {
        if (! $user instanceof User) {
            return null;
        }

        if (! $user->is_support) {
            return $user->company_id !== null ? (int) $user->company_id : null;
        }

        $id = self::selected();

        return $id !== null && Company::query()->whereKey($id)->where(Company::IS_ACTIVE, true)->exists() ? $id : null;
    }

    /** Empresa elegida por el soporte en esta sesión, si hay sesión. */
    public static function selected(): ?int
    {
        if (! app()->bound('request') || ! request()->hasSession()) {
            return null;
        }

        $id = (int) request()->session()->get(self::SESSION_KEY, 0);

        return $id > 0 ? $id : null;
    }
}
