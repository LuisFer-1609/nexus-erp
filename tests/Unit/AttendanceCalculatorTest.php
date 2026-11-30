<?php

use App\Models\Nexus\WorkSchedule;
use App\Services\AttendanceCalculator;

it('calculates delay and overtime for a late employee', function () {
    $schedule = new WorkSchedule([
        'check_in_time' => '09:00',
        'check_out_time' => '18:00',
        'is_rest_day' => false,
    ]);

    expect(app(AttendanceCalculator::class)->calculate($schedule, '09:18', '18:40'))
        ->toMatchArray([
            'late_minutes' => 18,
            'overtime_hours' => 0.67,
            'status' => 'late',
        ]);
});

it('returns absent when there is no check in', function () {
    $schedule = new WorkSchedule([
        'check_in_time' => '09:00',
        'check_out_time' => '18:00',
        'is_rest_day' => false,
    ]);

    expect(app(AttendanceCalculator::class)->calculate($schedule, null, null))
        ->toMatchArray([
            'late_minutes' => 0,
            'overtime_hours' => 0,
            'status' => 'absent',
        ]);
});

it('returns day off without calculating delay or overtime', function () {
    $schedule = new WorkSchedule([
        'check_in_time' => null,
        'check_out_time' => null,
        'is_rest_day' => true,
    ]);

    expect(app(AttendanceCalculator::class)->calculate($schedule, '10:00', '15:00'))
        ->toMatchArray([
            'late_minutes' => 0,
            'overtime_hours' => 0,
            'status' => 'day_off',
        ]);
});

it('calcula casos reales con horario de 9:00 a 18:00', function (string $in, ?string $out, int $late, float $overtime, int $early, int $worked, string $status) {
    $schedule = new WorkSchedule(['check_in_time' => '09:00:00', 'check_out_time' => '18:00:00', 'is_rest_day' => false]);

    expect((new AttendanceCalculator)->calculate($schedule, $in, $out))->toBe([
        'late_minutes' => $late, 'overtime_hours' => $overtime, 'early_leave_minutes' => $early, 'worked_seconds' => $worked, 'status' => $status,
    ]);
})->with([
    'madrugada, 27 segundos' => ['01:03:24', '01:03:51', 0, 0.0, 1016, 27, 'out_of_shift'],
    'jornada exacta' => ['09:00:00', '18:00:00', 0, 0.0, 0, 32400, 'on_time'],
    'segundos tarde no es retardo' => ['09:00:40', '18:00:00', 0, 0.0, 0, 32360, 'on_time'],
    'retardo y salida anticipada' => ['09:20:00', '17:00:00', 20, 0.0, 60, 27600, 'late'],
    'solo salida anticipada' => ['08:55:00', '13:00:00', 0, 0.0, 300, 14700, 'early_leave'],
    'horas extra' => ['09:00:00', '19:30:00', 0, 1.5, 0, 37800, 'on_time'],
    'entra después de la salida esperada' => ['19:00:00', '20:00:00', 600, 1.0, 0, 3600, 'late'],
    'sale después de medianoche' => ['09:00:00', '00:30:00', 0, 6.5, 0, 55800, 'on_time'],
    'aún sin salida' => ['09:10:00', null, 10, 0.0, 0, 0, 'late'],
]);

it('calcula un turno nocturno', function () {
    $schedule = new WorkSchedule(['check_in_time' => '22:00:00', 'check_out_time' => '06:00:00', 'is_rest_day' => false]);

    expect((new AttendanceCalculator)->calculate($schedule, '22:15:00', '05:30:00'))
        ->toMatchArray(['late_minutes' => 15, 'early_leave_minutes' => 30, 'worked_seconds' => 26100, 'overtime_hours' => 0.0]);
});
