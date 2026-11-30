<?php

namespace App\Services\Ai;

/**
 * Qué puede hacer Nexus según quién le habla. Se aplica en el código (herramientas
 * y contexto disponibles), no solo en las instrucciones al modelo.
 */
enum AccessLevel: string
{
    /** El dueño de la cuenta: todo lo que hace Nexus en la web. */
    case Owner = 'owner';

    /** Alguien a quien el dueño autorizó: datos y reportes, pero sin acciones. */
    case Trusted = 'trusted';

    /** Cualquier otra persona: ayuda general y análisis de lo que envía; sin datos de la empresa. */
    case Guest = 'guest';

    /**
     * Herramientas que puede usar el modelo con este nivel.
     *
     * @return list<string>
     */
    public function tools(): array
    {
        return match ($this) {
            self::Owner => ['consultar_datos', 'generar_reporte_pdf', 'novedades_plataforma', 'preparar_prenomina', 'pedir_aclaracion', 'sin_datos'],
            self::Trusted => ['consultar_datos', 'generar_reporte_pdf', 'novedades_plataforma', 'pedir_aclaracion', 'sin_datos'],
            self::Guest => ['novedades_plataforma', 'pedir_aclaracion'],
        };
    }

    public function canSeeCompanyData(): bool
    {
        return $this !== self::Guest;
    }
}
