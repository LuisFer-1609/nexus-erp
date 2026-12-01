<?php

namespace App\Services;

use App\Models\Nexus\Attendance;
use App\Models\Nexus\WorkSchedule;

/**
 * Calcula el resultado de un día a partir del horario y de las horas reales.
 * El retardo, la salida anticipada y las horas extra son minutos completos. Si la salida es menor que la entrada, cruza la medianoche.
 */
class AttendanceCalculator
{
    private const DAY = 86400;

    /**
     * @return array{late_minutes: int, overtime_hours: float, early_leave_minutes: int, worked_seconds: int, status: string}
     */
    public function calculate(WorkSchedule $schedule, ?string $checkIn, ?string $checkOut): array
    {
        $result = [
            'late_minutes' => 0,
            'overtime_hours' => 0.0,
            'early_leave_minutes' => 0,
            'worked_seconds' => $this->workedSeconds($checkIn, $checkOut),
            'status' => Attendance::STATUS_ON_TIME,
        ];

        if ($schedule->is_rest_day) {
            return [...$result, 'status' => Attendance::STATUS_DAY_OFF];
        }

        if ($checkIn === null) {
            return [...$result, 'status' => Attendance::STATUS_ABSENT];
        }

        $start = $this->seconds($schedule->check_in_time);
        $end = $this->seconds($schedule->check_out_time);
        if ($end <= $start) {
            $end += self::DAY;
        }

        $in = $this->seconds($checkIn);
        $result['late_minutes'] = intdiv(max(0, $in - $start), 60);

        if ($checkOut !== null) {
            $out = $this->seconds($checkOut);
            if ($out < $in) {
                $out += self::DAY;
            }

            // Sin un solo minuto dentro del horario no hubo jornada: ni retardo, ni extra, ni asistencia.
            if ($out <= $start) {
                return [
                    ...$result,
                    'early_leave_minutes' => intdiv($end - $out, 60),
                    'status' => Attendance::STATUS_OUT_OF_SHIFT,
                ];
            }

            // Solo es extra el tiempo realmente trabajado después de la salida esperada.
            $result['overtime_hours'] = round(intdiv(max(0, $out - max($end, $in)), 60) / 60, 2);
            $result['early_leave_minutes'] = intdiv(max(0, $end - $out), 60);
        }

        $result['status'] = $this->status($result);

        return $result;
    }

    /**
     * Estado que corresponde a los minutos calculados; descanso, falta y fuera de horario no cambian.
     *
     * @param  array{late_minutes: int, early_leave_minutes: int, status: string}  $result
     */
    public function status(array $result): string
    {
        return match (true) {
            in_array($result['status'], [Attendance::STATUS_DAY_OFF, Attendance::STATUS_ABSENT, Attendance::STATUS_OUT_OF_SHIFT], true) => $result['status'],
            $result['late_minutes'] > 0 => Attendance::STATUS_LATE,
            $result['early_leave_minutes'] > 0 => Attendance::STATUS_EARLY_LEAVE,
            default => Attendance::STATUS_ON_TIME,
        };
    }

    public function startsBeforeEnd(WorkSchedule $schedule, string $checkIn): bool
    {
        if ($schedule->is_rest_day) {
            return true;
        }

        $end = $this->seconds($schedule->check_out_time);

        return $this->seconds($checkIn) < ($end <= $this->seconds($schedule->check_in_time) ? $end + self::DAY : $end);
    }

    /** Segundos entre la entrada y la salida; 0 mientras falte alguna. */
    public function workedSeconds(?string $checkIn, ?string $checkOut): int
    {
        if ($checkIn === null || $checkOut === null) {
            return 0;
        }

        $in = $this->seconds($checkIn);
        $out = $this->seconds($checkOut);

        return $out < $in ? $out + self::DAY - $in : $out - $in;
    }

    private function seconds(string $time): int
    {
        [$hours, $minutes, $seconds] = array_map('intval', array_pad(explode(':', $time), 3, '0'));

        return $hours * 3600 + $minutes * 60 + $seconds;
    }
}
