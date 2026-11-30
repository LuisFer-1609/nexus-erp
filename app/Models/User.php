<?php

namespace App\Models;

use App\Models\Nexus\Company;
use App\Models\Nexus\Employee;
use App\Models\Nexus\Role;
use App\Support\ActiveCompany;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property int|null $company_id
 * @property int|null $employee_id
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Tabla de inicio de sesión de Laravel. No es la tabla `users` del ERP
     * (nexuserp.sql), que conserva su propia estructura.
     */
    public const TABLE = 'auth_users';

    /** Empresa del usuario (la usa Nexus IA para limitar las consultas). */
    public const COMPANY_ID = 'company_id';

    /** Empleado asociado para registrar asistencias, retardos y horas extra. */
    public const EMPLOYEE_ID = 'employee_id';

    protected $table = self::TABLE;

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, self::EMPLOYEE_ID);
    }

    /**
     * Puede usar el área de su empresa (web y WhatsApp): no es administrador de la
     * plataforma, ya activó su contraseña, tiene rol y su empresa existe y está activa.
     */
    public function hasCompanyAccess(): bool
    {
        if ($this->is_support) {
            return ActiveCompany::of($this) !== null;
        }

        return ! $this->is_platform_admin
            && $this->password_set_at !== null
            && $this->company_id !== null
            && $this->role_id !== null
            && Company::query()->whereKey($this->company_id)->where(Company::IS_ACTIVE, true)->exists();
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /** @return BelongsTo<Nexus\User, $this> */
    public function erpUser(): BelongsTo
    {
        return $this->belongsTo(Nexus\User::class, 'erp_user_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
            'is_support' => 'boolean',
            'password_set_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
