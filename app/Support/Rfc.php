<?php

namespace App\Support;

/**
 * Registro Federal de Contribuyentes: identifica a cada empresa al iniciar sesión.
 */
final class Rfc
{
    /** 3 letras (persona moral) o 4 (persona física), fecha AAMMDD y homoclave. */
    public const PATTERN = '/^[A-ZÑ&]{3,4}\d{2}(0[1-9]|1[0-2])(0[1-9]|[12]\d|3[01])[A-Z0-9]{3}$/u';

    /** RFC genéricos del SAT: los comparten muchos contribuyentes, no identifican a una empresa. */
    public const GENERIC = ['XAXX010101000', 'XEXX010101000'];

    /** Mayúsculas y sin espacios ni guiones. Cualquier valor que no sea texto queda vacío. */
    public static function normalize(mixed $value): string
    {
        return is_string($value)
            ? mb_strtoupper((string) preg_replace('/[\s-]+/u', '', $value))
            : '';
    }
}
