<?php

namespace App\Services;

use App\Models\Nexus\Attendance;
use App\Models\Nexus\Employee;
use App\Models\Nexus\User as NexusUser;
use App\Models\Nexus\WorkSchedule;
use App\Models\TimeCheck;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Sincroniza las checadas (time_checks) con la tabla `attendances` para calcular
 * automáticamente retardos (`late_minutes`), horas extra (`overtime_hours`) y
 * estatus laboral, dejándolos disponibles en Asistencias, Pre-nómina y Nexus IA.
 */
class TimeCheckAttendanceSync
{
    public function __construct(
        private readonly AttendanceCalculator $calculator,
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

        $candidates = Employee::query()
            ->with(['user', 'area', 'position', 'workSchedules'])
            ->where('status', 'activo')
            ->whereHas('user', fn ($q) => $q->where(NexusUser::COMPANY_ID, (int) $user->company_id))
            ->get();

        $targetName = $this->normalizeText($user->name);
        $emailLocal = $this->normalizeText(Str::before($user->email, '@'));

        foreach ($candidates as $candidate) {
            $fullName = $this->normalizeText(trim($candidate->user->name.' '.($candidate->user->last_name ?? '')));
            $nickname = $this->normalizeText((string) ($candidate->user->nickname ?? ''));

            if ($fullName !== '' && $fullName === $targetName) {
                return $candidate;
            }
            if ($nickname !== '' && $nickname === $emailLocal) {
                return $candidate;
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

    public function sync(TimeCheck $check, User $user): ?Attendance
    {
        $employee = $this->resolveEmployee($user);
        if ($employee === null) {
            return null;
        }

        $tz = (string) config('nexus_ai.report_timezone', 'America/Mexico_City');
        $localAt = CarbonImmutable::instance($check->checked_at)->setTimezone($tz);
        $localTime = $localAt->format('H:i:s');
        $attendanceDate = $this->resolveAttendanceDate($check, $employee, $localAt, $tz);

        $attendance = Attendance::query()->firstOrNew([
            Attendance::EMPLOYEE_ID => $employee->id,
            Attendance::ATTENDANCE_DATE => $attendanceDate->toDateString(),
        ]);

        if ($check->is_entry) {
            if ($attendance->check_in === null) {
                $attendance->check_in = $localTime;
            }
        } else {
            $attendance->check_out = $localTime;
        }

        $schedule = $this->scheduleForDate($employee, $attendanceDate);

        if ($schedule !== null) {
            $attendance->expected_check_in = $schedule->check_in_time;
            $attendance->expected_check_out = $schedule->check_out_time;

            if ($attendance->check_in !== null) {
                $calculated = $this->calculator->calculate(
                    $schedule,
                    $attendance->check_in,
                    $attendance->check_out,
                );
                $attendance->late_minutes = $calculated['late_minutes'];
                $attendance->overtime_hours = number_format($calculated['overtime_hours'], 2, '.', '');
                $attendance->status = $calculated['status'];
            } else {
                $attendance->late_minutes = 0;
                $attendance->overtime_hours = '0.00';
                $attendance->status = $schedule->is_rest_day ? 'day_off' : 'on_time';
            }
        } else {
            $attendance->late_minutes = (int) ($attendance->late_minutes ?? 0);
            $attendance->overtime_hours = $attendance->overtime_hours ?? '0.00';
            $attendance->status = $attendance->status ?: 'on_time';
        }

        if (! $attendance->exists) {
            $attendance->created_user_id = $user->id;
        } else {
            $attendance->updated_user_id = $user->id;
        }
        $attendance->save();

        $check->employee_id = $employee->id;
        $check->attendance_id = $attendance->id;
        $check->save();

        return $attendance;
    }

    private function resolveAttendanceDate(
        TimeCheck $check,
        Employee $employee,
        CarbonImmutable $localAt,
        string $tz,
    ): CarbonImmutable {
        if ($check->is_entry) {
            return $localAt->startOfDay();
        }

        $today = $localAt->startOfDay();
        $todayAttendance = Attendance::query()
            ->where(Attendance::EMPLOYEE_ID, $employee->id)
            ->whereDate(Attendance::ATTENDANCE_DATE, $today->toDateString())
            ->first();

        if ($todayAttendance !== null) {
            return $today;
        }

        // Si checó entrada antes de medianoche y sale al día siguiente, se asocia a esa entrada.
        $previousEntry = TimeCheck::query()
            ->where('user_id', $check->user_id)
            ->where('id', '<', $check->id)
            ->where('is_entry', true)
            ->orderByDesc('checked_at')
            ->orderByDesc('id')
            ->first();

        if ($previousEntry !== null) {
            $entryDate = CarbonImmutable::instance($previousEntry->checked_at)->setTimezone($tz)->startOfDay();
            $entryAttendance = Attendance::query()
                ->where(Attendance::EMPLOYEE_ID, $employee->id)
                ->whereDate(Attendance::ATTENDANCE_DATE, $entryDate->toDateString())
                ->whereNull(Attendance::CHECK_OUT)
                ->first();

            if ($entryAttendance !== null) {
                return $entryDate;
            }
        }

        return $today;
    }

    private function normalizeText(string $value): string
    {
        return Str::ascii(mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $value))));
    }
}
