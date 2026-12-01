<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\Nexus\Employee;
use App\Models\Nexus\User as NexusUser;
use App\Models\User;
use App\Notifications\CompanyInvitation;
use App\Services\TimeCheckAttendanceSync;
use App\Services\UserProvisioningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CompanyUserController extends Controller
{
    /** Sin RFC, los usuarios de la empresa no podrían iniciar sesión. */
    private const COMPANY_UNAVAILABLE = 'La empresa debe estar activa y tener un RFC registrado.';

    public function __construct(
        private readonly UserProvisioningService $provisioning,
        private readonly TimeCheckAttendanceSync $attendanceSync,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $autoEmail = filter_var($request->input('auto_email', false), FILTER_VALIDATE_BOOLEAN);
        $generatePassword = filter_var($request->input('generate_password', false), FILTER_VALIDATE_BOOLEAN);
        $rawEmail = Str::lower(trim((string) $request->input('email', '')));
        $request->merge(['email' => $rawEmail]);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'email' => [$autoEmail && $rawEmail === '' ? 'nullable' : 'required', 'email', 'max:255', 'unique:auth_users,email'],
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')->where('is_active', true)->whereNotNull('rfc')],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'employee_id' => ['nullable', 'integer'],
            'position_name' => ['nullable', 'string', 'max:120'],
            'company_domain_name' => ['nullable', 'string', 'max:120'],
        ], ['company_id.exists' => self::COMPANY_UNAVAILABLE]);

        $companyId = (int) $data['company_id'];
        $company = DB::table('companies')->where('id', $companyId)->first(['id', 'name', 'rfc']);
        if ($company === null) {
            throw ValidationException::withMessages(['company_id' => self::COMPANY_UNAVAILABLE]);
        }

        $linkedEmployee = null;
        if (! empty($data['employee_id'])) {
            $linkedEmployee = $this->resolveLinkableEmployee($companyId, (int) $data['employee_id']);
        }

        $resolvedName = trim((string) ($data['name'] ?? ''));
        if ($resolvedName === '' && $linkedEmployee !== null) {
            $resolvedName = trim(((string) ($linkedEmployee->user->name ?? '')).' '.((string) ($linkedEmployee->user->last_name ?? '')));
        }
        if ($resolvedName === '') {
            throw ValidationException::withMessages(['name' => 'El nombre es obligatorio.']);
        }

        $positionName = trim((string) ($data['position_name'] ?? ''));
        if ($positionName === '' && $linkedEmployee !== null) {
            $positionName = trim((string) ($linkedEmployee->position->name ?? ''));
        }

        $domainCompany = trim((string) ($data['company_domain_name'] ?? ''));
        if ($domainCompany === '') {
            $domainCompany = trim((string) ($company->name ?? 'empresa'));
        }

        $email = $rawEmail;
        if ($autoEmail && $email === '') {
            $firstNameForEmail = $linkedEmployee !== null
                ? trim((string) ($linkedEmployee->user->name ?? $resolvedName))
                : $resolvedName;
            $email = $this->provisioning->generateUniqueEmail($firstNameForEmail, $positionName, $domainCompany);
        }

        $plainPassword = $generatePassword ? $this->provisioning->generateSecurePassword(14) : null;
        $roleName = (string) (DB::table('roles')->where('id', $data['role_id'])->value('name') ?? '');
        $isAdmin = $roleName === 'Administrador';

        $user = DB::transaction(function () use ($data, $companyId, $resolvedName, $email, $linkedEmployee, $plainPassword, $isAdmin): User {
            if ($linkedEmployee !== null) {
                $erpUserId = (int) $linkedEmployee->id_user;
                DB::table('users')->where('id', $erpUserId)->update([
                    'company_id' => $companyId,
                    'role_id' => $data['role_id'],
                    'is_active' => true,
                    'is_admin' => $isAdmin,
                    'updated_at' => now(),
                ]);
            } else {
                $erpUserId = DB::table('users')->insertGetId([
                    'company_id' => $companyId,
                    'role_id' => $data['role_id'],
                    'name' => $resolvedName,
                    'passwd' => Hash::make(Str::random(64)),
                    'is_active' => true,
                    'is_admin' => $isAdmin,
                    'created_at' => now(),
                ]);
            }

            $user = User::query()->create([
                'name' => $resolvedName,
                'email' => $email,
                'password' => Hash::make($plainPassword ?? Str::random(64)),
            ]);

            $attributes = [
                'company_id' => $companyId,
                'role_id' => $data['role_id'],
                'erp_user_id' => $erpUserId,
                'employee_id' => $linkedEmployee?->id,
            ];

            if ($plainPassword !== null) {
                $attributes['email_verified_at'] = now();
                $attributes['password_set_at'] = now();
            }

            $user->forceFill($attributes)->save();

            return $user;
        });

        if ($plainPassword !== null) {
            $credentials = $this->provisioning->buildCredentialsPayload(
                companyName: (string) ($company->name ?? $domainCompany),
                companyRfc: (string) ($company->rfc ?? ''),
                employeeName: $resolvedName,
                employeeCode: $linkedEmployee !== null ? (string) ($linkedEmployee->code ?? '') : '',
                positionName: $positionName,
                roleName: $roleName,
                email: $email,
                plainPassword: $plainPassword,
                dailySalary: $linkedEmployee?->effectiveDailySalary(),
            );

            Inertia::flash('generatedCredentials', $credentials);
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => 'Usuario creado con credenciales seguras. Se generó el archivo .txt.',
            ]);

            return back()->with('success', 'Usuario creado con contraseña segura y archivo .txt listo.');
        }

        $this->invite($user);

        return back()->with('success', 'Usuario creado. Se procesó el correo de invitación.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is_platform_admin, 403);

        $data = $request->validate([
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')->where('is_active', true)->whereNotNull('rfc')],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'employee_id' => ['nullable', 'integer'],
        ], ['company_id.exists' => self::COMPANY_UNAVAILABLE]);

        if ($user->password_set_at !== null && (int) $user->company_id !== (int) $data['company_id']) {
            throw ValidationException::withMessages([
                'company_id' => 'No se puede cambiar de empresa a un usuario activo con historial en el CRM.',
            ]);
        }

        $hasEmployeeField = $request->has('employee_id');
        $linkedEmployee = null;
        if ($hasEmployeeField && ! empty($data['employee_id'])) {
            $linkedEmployee = $this->resolveLinkableEmployee((int) $data['company_id'], (int) $data['employee_id'], $user->id);
        }

        DB::transaction(function () use ($user, $data, $hasEmployeeField, $linkedEmployee): void {
            $isAdmin = DB::table('roles')->where('id', $data['role_id'])->value('name') === 'Administrador';
            $updateFields = [
                'company_id' => $data['company_id'],
                'role_id' => $data['role_id'],
            ];

            if ($hasEmployeeField) {
                $updateFields['employee_id'] = $linkedEmployee?->id;
                if ($linkedEmployee !== null) {
                    $updateFields['erp_user_id'] = (int) $linkedEmployee->id_user;
                }
            }

            $user->forceFill($updateFields)->save();

            if ($user->erp_user_id) {
                DB::table('users')->where('id', $user->erp_user_id)->update([
                    'company_id' => $data['company_id'],
                    'role_id' => $data['role_id'],
                    'is_admin' => $isAdmin,
                    'updated_at' => now(),
                ]);
            }

            if ($linkedEmployee !== null) {
                $this->attendanceSync->syncPending($user);
            }
        });

        return back()->with('success', 'Empresa, rol y vínculo actualizados.');
    }

    public function resend(User $user): RedirectResponse
    {
        abort_if($user->is_platform_admin || $user->password_set_at !== null, 403);

        $this->invite($user);

        return back()->with('success', 'Se procesó un nuevo correo de invitación.');
    }

    private function resolveLinkableEmployee(int $companyId, int $employeeId, ?int $ignoreUserId = null): Employee
    {
        $employee = Employee::query()
            ->with(['user', 'position'])
            ->whereKey($employeeId)
            ->where(Employee::STATUS, 'activo')
            ->whereHas('user', fn ($q) => $q->where(NexusUser::COMPANY_ID, $companyId))
            ->first();

        if ($employee === null) {
            throw ValidationException::withMessages([
                'employee_id' => 'El empleado seleccionado no existe, está inactivo o pertenece a otra empresa.',
            ]);
        }

        $takenBy = User::query()
            ->where(User::EMPLOYEE_ID, $employeeId)
            ->when($ignoreUserId !== null, fn ($q) => $q->whereKeyNot($ignoreUserId))
            ->value('name');

        if ($takenBy !== null) {
            throw ValidationException::withMessages([
                'employee_id' => "Ese empleado ya está vinculado a la cuenta de {$takenBy}.",
            ]);
        }

        return $employee;
    }

    private function invite(User $user): void
    {
        $token = Password::broker()->createToken($user);
        $user->notify(new CompanyInvitation($token));
    }
}
