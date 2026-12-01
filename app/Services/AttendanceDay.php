<?php

namespace App\Services;

use App\Models\Nexus\Attendance;
use App\Models\Nexus\WorkSchedule;
use Illuminate\Support\Collection;

/**
 * Calcula juntos los registros (cada entrada con su salida) de un empleado en un día. El
 * retardo es de la primera jornada y la salida anticipada de la última: salir a comer y
 * regresar no es ninguna de las dos.
 */
class AttendanceDay
{
    public function __construct(private readonly AttendanceCalculator $calculator) {}

    public function recalculate(int $employeeId, string $date, ?WorkSchedule $schedule): void
    {
        $records = Attendance::query()
            ->where(Attendance::EMPLOYEE_ID, $employeeId)
            ->whereDate(Attendance::ATTENDANCE_DATE, $date)
            ->whereNotNull(Attendance::CHECK_IN)
            ->orderBy(Attendance::CHECK_IN)
            ->orderBy(Attendance::ID)
            ->get();

        if ($schedule === null) {
            foreach ($records as $record) {
                $record->update(['worked_seconds' => $this->calculator->workedSeconds($record->check_in, $record->check_out)]);
            }

            return;
        }

        /** @var Collection<int, array{late_minutes: int, overtime_hours: float, early_leave_minutes: int, worked_seconds: int, status: string}> $results */
        $results = $records->map(fn (Attendance $r): array => $this->calculator->calculate($schedule, $r->check_in, $r->check_out));

        $inShift = $results->keys()->filter(fn (int $i): bool => $results[$i]['status'] !== Attendance::STATUS_OUT_OF_SHIFT);
        $first = $inShift->first();
        // Quien regresa después de su hora de salida ya no repone la jornada que dejó incompleta.
        $last = $inShift->filter(fn (int $i): bool => $this->calculator->startsBeforeEnd($schedule, $records[$i]->check_in))->last()
            ?? $results->keys()->last();

        foreach ($records as $i => $record) {
            $result = $this->calculator->calculate($schedule, $record->check_in, $record->check_out);
            if ($i !== $first) {
                $result['late_minutes'] = 0;
            }
            if ($i !== $last) {
                $result['early_leave_minutes'] = 0;
            }

            $record->update([
                ...$result,
                'status' => $this->calculator->status($result),
                'expected_check_in' => $schedule->check_in_time,
                'expected_check_out' => $schedule->check_out_time,
            ]);
        }
    }
}
