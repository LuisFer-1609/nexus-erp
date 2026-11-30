<?php

namespace App\Services\Ai;

use Carbon\CarbonImmutable;

/**
 * Las fechas con hora se guardan en UTC. Nexus las lee, filtra y muestra en la hora
 * local de la empresa (por defecto, la de Ciudad de México).
 */
final class LocalTime
{
    public static function timezone(): string
    {
        return (string) config('nexus_ai.report_timezone', 'America/Mexico_City');
    }

    /** Diferencia con UTC en formato «-06:00», para usarla en SQL. */
    public static function offset(): string
    {
        return CarbonImmutable::now(self::timezone())->format('P');
    }

    /** Expresión SQL que convierte una columna en UTC a la hora local. */
    public static function sql(string $wrappedColumn): string
    {
        return "CONVERT_TZ({$wrappedColumn}, '+00:00', '".self::offset()."')";
    }

    /** «2026-11-30 05:24:44» (UTC) → «2026-11-29 23:24:44» (hora local). */
    public static function fromUtc(mixed $value): mixed
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $value) !== 1) {
            return $value;
        }

        return CarbonImmutable::parse($value, 'UTC')->setTimezone(self::timezone())->format('Y-m-d H:i:s');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }
}
