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
use Illuminate\Validation\Rule;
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

        $lastCheck = TimeCheck::query()
            ->with('attendance')
            ->where('user_id', $user->id)
            ->orderByDesc('checked_at')
            ->orderByDesc('id')
            ->first();

        $nextIsEntry = $lastCheck === null ? true : ! $lastCheck->is_entry;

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

        $availableEmployees = $user->company_id !== null
            ? Employee::query()
                ->with(['user', 'area', 'position'])
                ->where('status', 'activo')
                ->whereHas('user', fn ($q) => $q->where(NexusUser::COMPANY_ID, (int) $user->company_id))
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
                ->all()
            : [];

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
            'availableEmployees' => $availableEmployees,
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

        $accuracy = isset($validated['accuracy_meters']) ? round((float) $validated['accuracy_meters'], 2) : null;
        $withinMargin = $accuracy === null ? true : $accuracy <= TimeCheck::MARGIN_METERS;

        /** @var array{check: TimeCheck, attendance: Attendance|null} $result */
        $result = DB::transaction(function () use ($user, $validated, $accuracy, $withinMargin, $sync): array {
            $last = TimeCheck::query()
                ->where('user_id', $user->id)
                ->orderByDesc('checked_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $isEntry = $last === null ? true : ! $last->is_entry;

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

            $attendance = $sync->sync($check, $user);

            return ['check' => $check, 'attendance' => $attendance];
        });

        $created = $result['check'];
        $attendance = $result['attendance'];
        $tz = (string) config('nexus_ai.report_timezone', 'America/Mexico_City');
        $hora = $created->checked_at->setTimezone($tz)->format('H:i');
        $tipo = $created->is_entry ? 'Entrada' : 'Salida';

        $extraNote = '';
        if ($attendance !== null) {
            if ($created->is_entry && $attendance->late_minutes > 0) {
                $extraNote = " ({$attendance->late_minutes} min de retardo)";
            } elseif (! $created->is_entry && (float) $attendance->overtime_hours > 0) {
                $extraNote = ' ('.(float) $attendance->overtime_hours.' h extra)';
            }
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "{$tipo} registrada a las {$hora}{$extraNote}.",
        ]);

        return back();
    }

    public function linkEmployee(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'employee_id' => [
                'nullable',
                'integer',
                Rule::exists('employees', 'id')->where(fn ($q) => $q->whereNull('deleted_at')),
            ],
        ]);

        $employeeId = $validated['employee_id'] ?? null;
        if ($employeeId !== null) {
            abort_unless($user->company_id !== null, 403);
            $belongs = Employee::query()
                ->whereKey((int) $employeeId)
                ->whereHas('user', fn ($q) => $q->where(NexusUser::COMPANY_ID, (int) $user->company_id))
                ->exists();
            abort_unless($belongs, 404);
        }

        $user->forceFill([User::EMPLOYEE_ID => $employeeId !== null ? (int) $employeeId : null])->save();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $employeeId !== null
                ? 'Cuenta vinculada con el empleado para registrar asistencias, retardos y horas extra.'
                : 'Se desvinculó el empleado de tu cuenta.',
        ]);

        return back();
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
                'status_label' => match ($attendance->status) {
                    'late', 'retardo' => 'Retardo',
                    'absent', 'falta' => 'Falta',
                    'day_off' => 'Descanso',
                    default => 'A tiempo',
                },
                'late_minutes' => (int) $attendance->late_minutes,
                'overtime_hours' => (float) $attendance->overtime_hours,
                'expected_check_in' => $attendance->expected_check_in ? substr($attendance->expected_check_in, 0, 5) : null,
                'expected_check_out' => $attendance->expected_check_out ? substr($attendance->expected_check_out, 0, 5) : null,
            ] : null,
        ];
    }
}
