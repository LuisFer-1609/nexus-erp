<?php

namespace App\Services\WhatsApp;

/**
 * Convierte las respuestas de Nexus (Markdown) al formato que entiende WhatsApp:
 * *negritas*, _cursivas_, viñetas «•» y sin tablas ni encabezados con «#».
 */
final class WhatsappFormatter
{
    /** WhatsApp corta los mensajes muy largos; se deja margen. */
    public const MAX_LENGTH = 3800;

    public function format(string $markdown): string
    {
        $lines = [];

        foreach (preg_split('/\R/u', trim($markdown)) ?: [] as $line) {
            // Filas separadoras de tablas Markdown («|---|:---:|»): se omiten.
            if (preg_match('/^\s*\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?\s*$/u', $line) === 1) {
                continue;
            }

            // Filas de tabla: las celdas se separan con «·».
            if (preg_match('/^\s*\|(.+)\|\s*$/u', $line, $row) === 1) {
                $cells = array_map('trim', explode('|', $row[1]));
                $line = implode(' · ', array_filter($cells, static fn (string $cell): bool => $cell !== ''));
            }

            // Encabezados: «## Título» → «*Título*».
            if (preg_match('/^\s*#{1,6}\s+(.+?)\s*#*\s*$/u', $line, $heading) === 1) {
                $line = '*'.$this->stripEmphasis($heading[1]).'*';
            }

            // Viñetas: «- algo» o «* algo» → «• algo» (respetando la sangría).
            $line = (string) preg_replace('/^(\s*)[-*+]\s+/u', '$1• ', $line);

            $lines[] = $line;
        }

        $text = implode("\n", $lines);

        // Énfasis: **negrita** y __negrita__ → *negrita*.
        $text = (string) preg_replace('/\*\*(.+?)\*\*/us', '*$1*', $text);
        $text = (string) preg_replace('/__(.+?)__/us', '*$1*', $text);

        // Enlaces: [texto](url) → texto (url).
        $text = (string) preg_replace('/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/u', '$1 ($2)', $text);

        // Sin más de una línea en blanco seguida.
        $text = trim((string) preg_replace("/\n{3,}/", "\n\n", $text));

        if (mb_strlen($text) > self::MAX_LENGTH) {
            $text = rtrim(mb_substr($text, 0, self::MAX_LENGTH - 1)).'…';
        }

        return $text;
    }

    private function stripEmphasis(string $text): string
    {
        return trim(str_replace(['**', '__'], '', $text));
    }
}
