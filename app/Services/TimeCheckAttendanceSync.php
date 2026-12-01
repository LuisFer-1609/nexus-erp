<?php

namespace App\Services;

use App\Models\Nexus\Attendance;
use App\Models\Nexus\Employee;
use App\Models\Nexus\User as NexusUser;
use App\Models\Nexus\WorkSchedule;
use App\Models\TimeCheck;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Sincroniza las checadas (time_checks) con la tabla `attendances` para calcular
 * automáticamente retardos (`late_minutes`), horas extra (`overtime_hours`) y
 * estatus laboral, dejándolos disponibles en Asistencias, Pre-nómina y Nexus IA.
 */
class TimeCheckAttendanceSync
{
    public function __construct(
        private readonly AttendanceDay $day,
        private readonly PreNominaService $preNomina,
    ) {}

    public function resolveEmployee(User $user): ?Employee
    {
        if ($user->employee_id !== null) {
            $linked = Employee::query()
                ->with(['user', 'area', 'position', 'workSchedules'])
                ->find($user->employee_id);

            if ($linked !== null && ($user->company_id === null || (int) $linked->user->company_id === (int) $user->company_id)) {
                return $linked;
            }
        }

        if ($user->company_id === null) {
            return null;
        }

        // Vínculo exacto: el empleado apunta al mismo usuario del ERP que esta cuenta.
        if ($user->erp_user_id !== null) {
            $byAccount = Employee::query()
                ->with(['user', 'area', 'position', 'workSchedules'])
                ->where(Employee::ID_USER, (int) $user->erp_user_id)
                ->where(Employee::STATUS, 'activo')
                ->whereHas('user', fn ($q) => $q->where(NexusUser::COMPANY_ID, (int) $user->company_id))
                ->first();

            if ($byAccount !== null) {
                $user->forceFill([User::EMPLOYEE_ID => $byAccount->id])->save();

                return $byAccount;
            }
        }

        return null;
    }

    public function scheduleForDate(Employee $employee, CarbonImmutable $date): ?WorkSchedule
    {
        return WorkSchedule::query()
            ->where(WorkSchedule::EMPLOYEE_ID, $employee->id)
            ->where(WorkSchedule::WEEKDAY, $date->dayOfWeekIso)
            ->where(WorkSchedule::VALID_FROM, '<=', $date->toDateString())
            ->where(function ($q) use ($date): void {
                $q->whereNull(WorkSchedule::VALID_TO)
                    ->orWhere(WorkSchedule::VALID_TO, '>=', $date->toDateString());
            })
            ->orderByDesc(WorkSchedule::VALID_FROM)
            ->first();
    }

    /**
     * Registra en Asistencias todas las checadas de la cuenta que aún no lo están, en
     * orden. Así, cuando la cuenta queda vinculada a un empleado, su bitácora se completa.
     * Devuelve la asistencia de la última checada, o null si no hay empleado vinculado.
     */
    public function syncPending(User $user): ?Attendance
    {
        $pending = TimeCheck::query()
            ->where('user_id', $user->id)
            ->whereNull('attendance_id')
            ->orderBy('checked_at')
            ->orderBy('id')
            ->get();

        $last = null;
        foreach ($pending as $check) {
            $attendance = $this->sync($check, $user);
            if ($attendance === null) {
                return null;
            }
            $last = $attendance;
        }

        return $last;
    }

    public function sync(TimeCheck $check, User $user): ?Attendance
    {
        $employee = $this->resolveEmployee($user);
        if ($employee === null) {
            return null;
        }

        $tz = (string) config('nexus_ai.report_timezone', 'America/Mexico_City');
        $localAt = CarbonImmutable::instance($check->checked_at)->setTimezone($tz);
        $localTime = $localAt->format('H:i:s');
        $attendance = $check->is_entry
            ? $this->openRecord($employee, $localAt->toDateString())
            : $this->recordToClose($check, $employee, $localAt->toDateString());

        $attendance->fill($check->is_entry
            ? ['check_in' => $localTime, 'status' => Attendance::STATUS_ON_TIME]
            : ['check_out' => $localTime]);

        if (! $attendance->exists) {
            $attendance->created_user_id = $user->id;
        } else {
            $attendance->updated_user_id = $user->id;
        }
        $attendance->save();

        $check->employee_id = $employee->id;
        $check->attendance_id = $attendance->id;
        $check->save();

        $date = $attendance->attendance_date->toDateString();
        $this->day->recalculate($employee->id, $date, $this->scheduleForDate($employee, CarbonImmutable::parse($date)));
        $this->preNomina->syncEmployeeDate($employee->id, $date);

        return $attendance->refresh();
    }

    /** Cada entrada abre un registro nuevo; solo aprovecha el de una falta que se haya anotado ese día. */
    private function openRecord(Employee $employee, string $date): Attendance
    {
        return Attendance::query()
            ->where(Attendance::EMPLOYEE_ID, $employee->id)
            ->whereDate(Attendance::ATTENDANCE_DATE, $date)
            ->whereNull(Attendance::CHECK_IN)
            ->whereNull(Attendance::CHECK_OUT)
            ->first() ?? $this->newRecord($employee, $date);
    }

    /** La salida cierra el registro de su entrada, aunque haya sido antes de medianoche. */
    private function recordToClose(TimeCheck $check, Employee $employee, string $date): Attendance
    {
        $entry = TimeCheck::query()
            ->where('user_id', $check->user_id)
            ->where('id', '<', $check->id)
            ->where('employee_id', $employee->id)
            ->orderByDesc('checked_at')
            ->orderByDesc('id')
            ->first();

        $open = $entry?->is_entry
            ? Attendance::query()->whereKey($entry->attendance_id)->whereNull(Attendance::CHECK_OUT)->first()
            : null;

        return $open ?? $this->newRecord($employee, $date);
    }

    private function newRecord(Employee $employee, string $date): Attendance
    {
        return new Attendance([
            Attendance::EMPLOYEE_ID => $employee->id,
            Attendance::ATTENDANCE_DATE => $date,
            Attendance::STATUS => Attendance::STATUS_ON_TIME,
        ]);
    }
}
