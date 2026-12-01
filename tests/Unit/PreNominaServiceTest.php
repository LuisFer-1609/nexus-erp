<?php

use App\Models\Nexus\PayrollFrequency;
use App\Services\PreNominaService;

it('calcula los días esperados para frecuencias estándar y personalizadas (incluyendo 12 y 45 días)', function (
    string $name,
    int $freqDays,
    string $start,
    string $end,
    int $expected,
) {
    $service = new PreNominaService;
    $frequency = new PayrollFrequency([
        PayrollFrequency::NAME => $name,
        PayrollFrequency::DAYS => $freqDays,
    ]);

    expect($service->expectedPeriodDays($start, $end, $frequency))->toBe($expected);
})->with([
    'semanal 7 días' => ['Semanal', 7, '2026-11-30', '2026-12-06', 7],
    'docenal 12 días' => ['Docenal', 12, '2026-12-01', '2026-12-12', 12],
    'catorcenal 14 días' => ['Catorcenal', 14, '2026-12-01', '2026-12-14', 14],
    'quincenal primera mitad' => ['Quincenal', 15, '2026-11-01', '2026-11-15', 15],
    'quincenal segunda mitad de mes de 31 días' => ['Quincenal', 15, '2026-10-16', '2026-10-31', 15],
    'quincenal segunda mitad de febrero (28 días)' => ['Quincenal', 15, '2026-02-16', '2026-02-28', 15],
    'mensual completo de 31 días' => ['Mensual', 30, '2026-10-01', '2026-10-31', 30],
    'mensual completo de febrero (28 días)' => ['Mensual', 30, '2026-02-01', '2026-02-28', 30],
    'frecuencia larga de 45 días' => ['Especial 45', 45, '2026-11-01', '2026-12-15', 45],
    'rango manual reducido en quincenal' => ['Quincenal', 15, '2026-11-01', '2026-11-10', 10],
]);

it('calcula percepciones, deducciones, salidas anticipadas, IMSS e ISR correctamente', function () {
    $service = new PreNominaService;

    // 1 día trabajado + 1 retardo ($50) + 120 min salida anticipada ($125) + 2h extra ($300)
    $result = $service->calculateMonetaryTotals(
        daysWorked: 1,
        delays: 1,
        absences: 0,
        extraHours: 2.0,
        earlyLeaveMinutes: 120,
        dailySalary: 500.0,
        overtimeRate: 150.0,
    );

    expect($result['salary'])->toBe(500.0)
        ->and($result['overtime'])->toBe(300.0)
        ->and($result['perceptions'])->toBe(800.0)
        ->and($result['delaysPenalty'])->toBe(50.0)
        ->and($result['earlyLeavePenalty'])->toBe(125.0)
        ->and($result['absencesPenalty'])->toBe(0.0)
        ->and($result['imss'])->toBe(13.63)
        ->and($result['isr'])->toBe(43.25)
        ->and($result['deductions'])->toBe(231.88)
        ->and($result['net'])->toBe(568.12);
});

it('aplica tasa progresiva de ISR cuando las percepciones superan $10,000 MXN', function () {
    $service = new PreNominaService;

    // 30 días * $500 = $15,000 (> $10,000 => ISR 8.8%)
    $monthly = $service->calculateMonetaryTotals(
        daysWorked: 30,
        delays: 0,
        absences: 0,
        extraHours: 0.0,
        earlyLeaveMinutes: 0,
        dailySalary: 500.0,
        overtimeRate: 150.0,
    );

    // 12 días * $500 = $6,000 (<= $10,000 => ISR 5.5%)
    $twelveDays = $service->calculateMonetaryTotals(
        daysWorked: 12,
        delays: 0,
        absences: 0,
        extraHours: 0.0,
        earlyLeaveMinutes: 0,
        dailySalary: 500.0,
        overtimeRate: 150.0,
    );

    expect($monthly['perceptions'])->toBe(15000.0)
        ->and($monthly['imss'])->toBe(408.75)
        ->and($monthly['isr'])->toBe(1284.03)
        ->and($monthly['net'])->toBe(13307.22)
        ->and($twelveDays['perceptions'])->toBe(6000.0)
        ->and($twelveDays['imss'])->toBe(163.5)
        ->and($twelveDays['isr'])->toBe(321.01)
        ->and($twelveDays['net'])->toBe(5515.49);
});

it('nunca devuelve un neto negativo aunque las deducciones superen las percepciones', function () {
    $service = new PreNominaService;

    $result = $service->calculateMonetaryTotals(
        daysWorked: 1,
        delays: 2,
        absences: 3,
        extraHours: 0.0,
        earlyLeaveMinutes: 60,
        dailySalary: 500.0,
        overtimeRate: 150.0,
        customDeductions: 500.0,
    );

    expect($result['net'])->toBe(0.0)
        ->and($result['deductions'])->toBeGreaterThan($result['perceptions']);
});

it('calcula segundos trabajados de respaldo para turnos normales y nocturnos', function () {
    $service = new PreNominaService;

    expect($service->computeFallbackWorkedSeconds('09:00:00', '18:00:00'))->toBe(32400)
        ->and($service->computeFallbackWorkedSeconds('22:00:00', '06:00:00'))->toBe(28800)
        ->and($service->computeFallbackWorkedSeconds('09:00:00', null))->toBe(0);
});

it('normaliza los estados de período de nómina correctamente', function (string $raw, string $expected) {
    $service = new PreNominaService;

    expect($service->normalizePeriodStatus($raw))->toBe($expected);
})->with([
    'vacío' => ['', 'Borrador'],
    'borrador' => ['borrador', 'Borrador'],
    'calculado' => ['calculado', 'En Revisión'],
    'en revision sin acento' => ['en revision', 'En Revisión'],
    'aprobado' => ['aprobado', 'Aprobado RH'],
    'cerrado' => ['cerrado', 'Cerrado'],
    'exportado' => ['exportado', 'Cerrado'],
]);
