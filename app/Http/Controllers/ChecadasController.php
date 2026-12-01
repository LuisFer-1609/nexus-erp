<?php

namespace App\Http\Controllers;

use App\Models\Nexus\Attendance;
use App\Models\Nexus\Employee;
use App\Models\Nexus\User as NexusUser;
use App\Models\TimeCheck;
use App\Models\User;
use App\Services\TimeCheckAttendanceSync;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Registro de entradas y salidas con geolocalización real del navegador.
 * Cada checada detecta el último registro del usuario, alterna `is_entry` y,
 * cuando la cuenta está vinculada a un empleado, registra la asistencia en
 * `attendances` con retardos y horas extra para Asistencias y Nexus IA.
 */
class ChecadasController extends Controller
{
    public function index(Request $request, TimeCheckAttendanceSync $sync): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $date = trim($request->string('date')->toString());
        $tz = (string) config('nexus_ai.report_timezone', 'America/Mexico_City');

        $lastCheck = $sync->latestCheckFor($user);
        $nextIsEntry = $sync->nextIsEntry($lastCheck);

        $query = TimeCheck::query()
            ->with('attendance')
            ->where('user_id', $user->id)
            ->orderByDesc('checked_at')
            ->orderByDesc('id');

        if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $date, $tz)->startOfDay()->utc();
            $end = CarbonImmutable::createFromFormat('!Y-m-d', $date, $tz)->endOfDay()->utc();
            $query->whereBetween('checked_at', [$start, $end]);
        }

        $checks = $query
            ->limit(200)
            ->get()
            ->map(fn (TimeCheck $check): array => self::serialize($check))
            ->values()
            ->all();

        $linked = $sync->resolveEmployee($user);
        $todaySchedule = $linked !== null
            ? $sync->scheduleForDate($linked, CarbonImmutable::now($tz))
            : null;

        $canManageLinks = self::canManageLinks($user);
        [$availableEmployees, $accounts] = $canManageLinks ? $this->linkOptions((int) $user->company_id) : [[], []];

        return Inertia::render('Checadas', [
            'nextIsEntry' => $nextIsEntry,
            'lastCheck' => $lastCheck !== null ? self::serialize($lastCheck) : null,
            'checks' => $checks,
            'filters' => [
                'date' => $date,
            ],
            'marginMeters' => TimeCheck::MARGIN_METERS,
            'linkedEmployee' => $linked !== null ? [
                'id' => (int) $linked->id,
                'code' => (string) ($linked->code ?? ''),
                'name' => trim($linked->user->name.' '.($linked->user->last_name ?? '')),
                'area' => (string) ($linked->area->name ?? ''),
                'position' => (string) ($linked->position->name ?? ''),
                'todaySchedule' => $todaySchedule !== null ? [
                    'is_rest_day' => (bool) $todaySchedule->is_rest_day,
                    'start' => $todaySchedule->check_in_time ? substr($todaySchedule->check_in_time, 0, 5) : null,
                    'end' => $todaySchedule->check_out_time ? substr($todaySchedule->check_out_time, 0, 5) : null,
                ] : null,
            ] : null,
            'canManageLinks' => $canManageLinks,
            'availableEmployees' => $availableEmployees,
            'accounts' => $accounts,
        ]);
    }

    public function store(Request $request, TimeCheckAttendanceSync $sync): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_meters' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ], [
            'latitude.required' => 'No se recibió la latitud de tu ubicación.',
            'longitude.required' => 'No se recibió la longitud de tu ubicación.',
        ]);

        // Una checada sin empleado no llega a Asistencias: no se permite.
        if ($sync->resolveEmployee($user) === null) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Tu cuenta no está vinculada a un empleado. Pide a Recursos Humanos o al administrador que la vincule para poder checar.',
            ]);

            return back();
        }

        $accuracy = isset($validated['accuracy_meters']) ? round((float) $validated['accuracy_meters'], 2) : null;
        $withinMargin = $accuracy === null ? true : $accuracy <= TimeCheck::MARGIN_METERS;

        /** @var array{check: TimeCheck, attendance: Attendance|null} $result */
        $result = DB::transaction(function () use ($user, $validated, $accuracy, $withinMargin, $sync): array {
            $last = $sync->latestCheckFor($user, lock: true);
            $isEntry = $sync->nextIsEntry($last);

            $check = TimeCheck::query()->create([
                'company_id' => $user->company_id,
                'user_id' => $user->id,
                'is_entry' => $isEntry,
                'checked_at' => now(),
                'latitude' => round((float) $validated['latitude'], 7),
                'longitude' => round((float) $validated['longitude'], 7),
                'accuracy_meters' => $accuracy,
                'within_margin' => $withinMargin,
            ]);

            // La checada actual y las anteriores que aún no estaban en Asistencias.
            $attendance = $sync->syncPending($user);

            return ['check' => $check, 'attendance' => $attendance];
        });

        $created = $result['check'];
        $attendance = $result['attendance'];
        $tz = (string) config('nexus_ai.report_timezone', 'America/Mexico_City');
        $local = $created->checked_at->setTimezone($tz);
        $hora = $local->format('g:i').($local->hour < 12 ? ' a.m.' : ' p.m.');
        $tipo = $created->is_entry ? 'Entrada' : 'Salida';

        $extraNote = '';
        if ($attendance !== null) {
            if ($created->is_entry && $attendance->late_minutes > 0) {
                $extraNote = " ({$attendance->late_minutes} min de retardo)";
            } elseif (! $created->is_entry && (float) $attendance->overtime_hours > 0) {
                $extraNote = ' ('.(float) $attendance->overtime_hours.' h extra)';
            } elseif (! $created->is_entry && (int) $attendance->early_leave_minutes > 0) {
                $extraNote = " (salida anticipada {$attendance->early_leave_minutes} min)";
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$tipo} registrada a las {$hora}{$extraNote}"]);

        return back();
    }

    /** Vincula una cuenta de la empresa con un empleado. Solo Administrador o Recursos Humanos. */
    public function linkEmployee(Request $request, TimeCheckAttendanceSync $sync): RedirectResponse
    {
        $manager = $request->user();
        abort_unless($manager instanceof User && self::canManageLinks($manager), 403);
        $companyId = (int) $manager->company_id;

        $validated = $request->validate([
            'user_id' => ['required', 'integer'],
            'employee_id' => ['nullable', 'integer'],
        ]);

        $account = User::query()
            ->whereKey((int) $validated['user_id'])
            ->where(User::COMPANY_ID, $companyId)
            ->where('is_platform_admin', false)
            ->where('is_support', false)
            ->first();
        abort_if($account === null, 404);

        $employeeId = isset($validated['employee_id']) ? (int) $validated['employee_id'] : null;
        if ($employeeId !== null) {
            $belongs = Employee::query()
                ->whereKey($employeeId)
                ->where(Employee::STATUS, 'activo')
                ->whereHas('user', fn ($q) => $q->where(NexusUser::COMPANY_ID, $companyId))
                ->exists();
            abort_unless($belongs, 404);

            $takenBy = User::query()->where(User::EMPLOYEE_ID, $employeeId)->whereKeyNot($account->id)->value('name');
            if ($takenBy !== null) {
                throw ValidationException::withMessages(['employee_id' => "Ese empleado ya está vinculado a la cuenta de {$takenBy}."]);
            }
        }

        $account->forceFill([User::EMPLOYEE_ID => $employeeId])->save();

        // Si esa cuenta tenía checadas que aún no estaban en Asistencias, se registran.
        $backfilled = 0;
        if ($employeeId !== null) {
            $backfilled = TimeCheck::query()->where('user_id', $account->id)->whereNull('attendance_id')->count();
            DB::transaction(fn () => $sync->syncPending($account));
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $employeeId !== null
                ? "Cuenta de {$account->name} vinculada con el empleado."
                    .($backfilled > 0 ? " Se registraron {$backfilled} checada(s) anteriores en Asistencias." : '')
                : "Se desvinculó el empleado de la cuenta de {$account->name}.",
        ]);

        return back();
    }

    public static function canManageLinks(User $user): bool
    {
        return $user->company_id !== null && in_array($user->role?->name, ['Administrador', 'Recursos Humanos'], true);
    }

    /**
     * Empleados activos y cuentas de la empresa, para vincularlos.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function linkOptions(int $companyId): array
    {
        $employees = Employee::query()
            ->with(['user', 'area', 'position'])
            ->where(Employee::STATUS, 'activo')
            ->whereHas('user', fn ($q) => $q->where(NexusUser::COMPANY_ID, $companyId))
            ->orderBy(Employee::CODE)
            ->get()
            ->map(fn (Employee $emp): array => [
                'id' => (int) $emp->id,
                'code' => (string) ($emp->code ?? ''),
                'name' => trim($emp->user->name.' '.($emp->user->last_name ?? '')),
                'area' => (string) ($emp->area->name ?? ''),
                'position' => (string) ($emp->position->name ?? ''),
            ])
            ->values()
            ->all();

        $accounts = User::query()
            ->where(User::COMPANY_ID, $companyId)
            ->where('is_platform_admin', false)
            ->where('is_support', false)
            ->orderBy('name')
            ->get(['id', 'name', 'email', User::EMPLOYEE_ID])
            ->map(fn (User $u): array => [
                'id' => (int) $u->id,
                'name' => (string) $u->name,
                'email' => (string) $u->email,
                'employee_id' => $u->employee_id !== null ? (int) $u->employee_id : null,
            ])
            ->values()
            ->all();

        return [array_values($employees), array_values($accounts)];
    }

    /**
     * @return array{
     *   id: int,
     *   is_entry: bool,
     *   type_label: string,
     *   checked_at: string,
     *   date: string,
     *   time: string,
     *   latitude: float,
     *   longitude: float,
     *   accuracy_meters: float|null,
     *   within_margin: bool,
     *   attendance: array{
     *     id: int,
     *     status: string,
     *     status_label: string,
     *     late_minutes: int,
     *     early_leave_minutes: int,
     *     worked_seconds: int,
     *     overtime_hours: float,
     *     expected_check_in: string|null,
     *     expected_check_out: string|null
     *   }|null
     * }
     */
    public static function serialize(TimeCheck $check): array
    {
        $tz = (string) config('nexus_ai.report_timezone', 'America/Mexico_City');
        $local = $check->checked_at->setTimezone($tz);
        $attendance = $check->relationLoaded('attendance') ? $check->attendance : null;

        return [
            'id' => (int) $check->id,
            'is_entry' => (bool) $check->is_entry,
            'type_label' => $check->is_entry ? 'Entrada' : 'Salida',
            'checked_at' => $check->checked_at->toIso8601String(),
            'date' => $local->format('Y-m-d'),
            'time' => $local->format('H:i:s'),
            'latitude' => (float) $check->latitude,
            'longitude' => (float) $check->longitude,
            'accuracy_meters' => $check->accuracy_meters !== null ? (float) $check->accuracy_meters : null,
            'within_margin' => (bool) $check->within_margin,
            'attendance' => $attendance !== null ? [
                'id' => (int) $attendance->id,
                'status' => (string) $attendance->status,
                'status_label' => Attendance::statusLabel($attendance->status),
                'late_minutes' => (int) $attendance->late_minutes,
                'early_leave_minutes' => (int) ($attendance->early_leave_minutes ?? 0),
                'worked_seconds' => (int) ($attendance->worked_seconds ?? 0),
                'overtime_hours' => (float) $attendance->overtime_hours,
                'expected_check_in' => $attendance->expected_check_in ? substr($attendance->expected_check_in, 0, 5) : null,
                'expected_check_out' => $attendance->expected_check_out ? substr($attendance->expected_check_out, 0, 5) : null,
            ] : null,
        ];
    }
}
