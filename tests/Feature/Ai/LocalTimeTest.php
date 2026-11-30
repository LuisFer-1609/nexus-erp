<?php

use App\Services\Ai\LocalTime;

test('convierte una fecha con hora de UTC a la hora local y deja igual lo demás', function () {
    config(['nexus_ai.report_timezone' => 'America/Mexico_City']);

    expect(LocalTime::fromUtc('2026-11-30 05:24:44'))->toBe('2026-11-29 23:24:44')
        ->and(LocalTime::fromUtc('2026-11-30'))->toBe('2026-11-30')
        ->and(LocalTime::fromUtc('08:00:00'))->toBe('08:00:00')
        ->and(LocalTime::fromUtc(null))->toBeNull()
        ->and(LocalTime::offset())->toBe('-06:00')
        ->and(LocalTime::sql('`t0`.`checked_at`'))->toBe("CONVERT_TZ(`t0`.`checked_at`, '+00:00', '-06:00')");
});
