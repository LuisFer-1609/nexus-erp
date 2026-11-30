<?php

namespace App\Services\Ai\Tools;

use App\Models\AiPendingAction;
use App\Services\Ai\AccessLevel;
use App\Services\Ai\Actions\PendingActionService;
use App\Services\Ai\Documents\ColumnPolicy;
use App\Services\Ai\Documents\LabelResolver;
use App\Services\Ai\Documents\TenantRowReader;
use App\Services\Ai\Exceptions\AiUnavailableException;
use App\Services\Ai\NexusAssistant;
use App\Services\Ai\Payroll\PreNominaService;
use App\Services\Ai\Reports\ChartRenderer;
use App\Services\Ai\Reports\ReportService;
use App\Services\Ai\Schema\SchemaCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Herramientas que Nexus puede usar durante una conversación. Todas operan
 * dentro de la empresa del usuario. Las que modifican datos (pre-nómina) solo
 * proponen una acción: se ejecuta cuando el usuario la confirma.
 */
class Toolbox
{
    private ?DataQueryService $data = null;

    private ?SchemaDescriber $describer = null;

    public function __construct(
        private readonly int $companyId,
        private readonly ?int $userId,
        private readonly string $userName,
        private readonly PendingActionService $actions,
        private readonly ReportService $reports,
        private readonly PreNominaService $payroll,
        private readonly PlatformUpdates $updates,
        private readonly AccessLevel $access = AccessLevel::Owner,
    ) {}

    public function access(): AccessLevel
    {
        return $this->access;
    }

    /**
     * Resumen de tablas y columnas consultables para el prompt del sistema.
     * Cadena vacía si la base de datos no permite descubrir el esquema.
     */
    public function schemaDescription(): string
    {
        // Quien no puede ver datos de la empresa tampoco recibe la lista de tablas.
        if (! $this->access->canSeeCompanyData()) {
            return '';
        }

        try {
            return Cache::remember('nexus_ai:schema_text', 300, function (): string {
                $this->boot();

                return (string) $this->describer?->describe();
            });
        } catch (Throwable $e) {
            Log::info('Nexus IA: no se pudo describir el esquema: '.$e->getMessage());

            return '';
        }
    }

    /**
     * Declaración de funciones en el formato de la API de Gemini.
     *
     * @return list<array<string, mixed>>
     */
    public function declarations(): array
    {
        $allowed = $this->access->tools();
        $declarations = array_values(array_filter(
            $this->allDeclarations(),
            static fn (array $declaration): bool => in_array($declaration['name'], $allowed, true),
        ));

        return [['functionDeclarations' => $declarations]];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function allDeclarations(): array
    {
        $query = ['type' => 'OBJECT', 'properties' => $this->queryProperties(), 'required' => ['tabla']];

        return [

            [
                'name' => 'consultar_datos',
                'description' => 'Consulta datos reales de la empresa del usuario (siempre limitados a su empresa). Úsala para conteos, totales, promedios, listados, filtros por fecha, estado o nombre y agrupaciones. No escribas SQL: describe la consulta. Si no conoces los valores exactos de una columna de texto, primero agrupa por esa columna para verlos.',
                'parameters' => $query,
            ],
            [
                'name' => 'generar_reporte_pdf',
                'description' => 'Genera un documento PDF profesional con la plantilla de Nexus. Sirve tanto para reportes con datos de la empresa como para documentos escritos (novedades, guías, explicaciones, propuestas). Cada sección es de un solo tipo: «datos» (lleva «consulta» y el sistema pone las cifras reales), «texto» (párrafos y/o puntos que redactas tú) o «novedades» (el sistema inserta las novedades reales de la plataforma). Usa secciones de datos SOLO si lo que se pide son datos de la empresa: nunca metas consultas, tablas ni gráficas para rellenar un documento que no las pide. El PDF aparece como tarjeta de descarga en el chat.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'titulo' => ['type' => 'STRING', 'description' => 'Título claro y específico del documento.'],
                        'subtitulo' => ['type' => 'STRING', 'description' => 'Periodo o alcance, por ejemplo «Noviembre de 2026». Opcional.'],
                        'introduccion' => ['type' => 'STRING', 'description' => 'Uno o dos párrafos breves: de qué trata el documento y para qué sirve. Sin cifras de la empresa (esas van en secciones de datos). Opcional pero recomendada.'],
                        'secciones' => [
                            'type' => 'ARRAY',
                            'description' => 'Secciones en orden lógico (máximo 12).',
                            'items' => [
                                'type' => 'OBJECT',
                                'properties' => [
                                    'titulo' => ['type' => 'STRING', 'description' => 'Encabezado de la sección.'],
                                    'tipo' => ['type' => 'STRING', 'description' => 'datos, texto o novedades.'],
                                    'descripcion' => ['type' => 'STRING', 'description' => 'Una línea que explica qué muestra la sección, sin cifras. Opcional.'],
                                    'parrafos' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'], 'description' => 'Solo tipo texto: párrafos redactados con claridad.'],
                                    'puntos' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'], 'description' => 'Solo tipo texto: lista de puntos breves.'],
                                    'limite' => ['type' => 'INTEGER', 'description' => 'Solo tipo novedades: cuántas novedades incluir (por defecto 12).'],
                                    'encabezados' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'], 'description' => 'Solo tipo datos: encabezados EN ESPAÑOL, en el mismo orden y cantidad que las columnas del resultado (primero las de agrupación y luego las agregaciones).'],
                                    'consulta' => ['type' => 'OBJECT', 'properties' => $this->queryProperties(), 'required' => ['tabla'], 'description' => 'Solo tipo datos.'],
                                    'grafica' => [
                                        'type' => 'OBJECT',
                                        'description' => 'Va dentro de la sección, al mismo nivel que «consulta» (no dentro de «consulta»). Solo tipo datos y solo si aporta: comparar al menos 2 categorías o ver una tendencia de una magnitud real (conteos, totales, promedios). Nunca grafiques identificadores ni códigos. Los valores los calcula el sistema.',
                                        'properties' => [
                                            'tipo' => ['type' => 'STRING', 'description' => 'barras (comparar), lineas (tendencia en el tiempo), pastel o dona (proporciones de un total).'],
                                            'columna_etiqueta' => ['type' => 'INTEGER', 'description' => 'Índice (desde 0) de la columna con las categorías o nombres.'],
                                            'columna_valor' => ['type' => 'INTEGER', 'description' => 'Índice (desde 0) de la columna numérica a graficar.'],
                                        ],
                                        'required' => ['tipo', 'columna_etiqueta', 'columna_valor'],
                                    ],
                                ],
                                'required' => ['titulo'],
                            ],
                        ],
                        'conclusion' => ['type' => 'STRING', 'description' => 'Cierre breve: conclusiones o siguientes pasos, solo si se desprenden de lo que muestra el documento. No repitas la introducción ni inventes cifras. Opcional.'],
                    ],
                    'required' => ['titulo', 'secciones'],
                ],
            ],
            [
                'name' => 'novedades_plataforma',
                'description' => 'Devuelve las novedades y actualizaciones recientes de la plataforma. Úsala cuando pregunten qué hay de nuevo, qué cambió o qué actualizaciones hay. Explícalas en lenguaje sencillo para un usuario de negocio.',
                'parameters' => ['type' => 'OBJECT', 'properties' => ['limite' => ['type' => 'INTEGER', 'description' => 'Cuántas novedades (por defecto 12).']]],
            ],
            [
                'name' => 'preparar_prenomina',
                'description' => 'Calcula una vista previa de la pre-nómina de un periodo con las asistencias y deja lista la acción para generarla. NO genera nada todavía: el usuario debe confirmarla con un botón. Después de usarla, resume la vista previa y pídele que confirme.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'inicio' => ['type' => 'STRING', 'description' => 'Fecha de inicio AAAA-MM-DD.'],
                        'fin' => ['type' => 'STRING', 'description' => 'Fecha de fin AAAA-MM-DD.'],
                        'frecuencia' => ['type' => 'STRING', 'description' => 'semanal, quincenal o mensual. Si se omite se deduce de la duración.'],
                    ],
                    'required' => ['inicio', 'fin'],
                ],
            ],
            [
                'name' => 'pedir_aclaracion',
                'description' => 'Úsala cuando falte un dato esencial para ayudar (por ejemplo, de qué periodo quiere el reporte). Formula UNA pregunta breve.',
                'parameters' => ['type' => 'OBJECT', 'properties' => ['pregunta' => ['type' => 'STRING', 'description' => 'La pregunta para el usuario.']], 'required' => ['pregunta']],
            ],
            [
                'name' => 'sin_datos',
                'description' => 'Úsala cuando la pregunta no se pueda responder con los datos de la empresa ni con las demás herramientas.',
                'parameters' => ['type' => 'OBJECT', 'properties' => ['motivo' => ['type' => 'STRING', 'description' => 'Por qué no hay información.']]],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     */
    public function execute(string $name, array $args): ToolOutcome
    {
        if (! in_array($name, array_column($this->allDeclarations(), 'name'), true)) {
            return new ToolOutcome(['error' => "Herramienta desconocida: {$name}."]);
        }

        // Segunda barrera: aunque el modelo pida una herramienta que no se le declaró, no se ejecuta.
        if (! in_array($name, $this->access->tools(), true)) {
            return new ToolOutcome(['error' => 'No tienes permiso para usar esa herramienta en esta conversación.']);
        }

        try {
            return match ($name) {
                'consultar_datos' => $this->consultarDatos($args),
                'generar_reporte_pdf' => $this->generarReporte($args),
                'novedades_plataforma' => $this->novedades($args),
                'preparar_prenomina' => $this->prepararPrenomina($args),
                'pedir_aclaracion' => new ToolOutcome(['ok' => true], final: trim((string) ($args['pregunta'] ?? '')) ?: NexusAssistant::NO_INFO),
                'sin_datos' => new ToolOutcome(['ok' => true], final: NexusAssistant::NO_INFO),
                default => new ToolOutcome(['error' => "Herramienta desconocida: {$name}."]),
            };
        } catch (InvalidToolCallException $e) {
            return new ToolOutcome(['error' => $e->getMessage()]);
        } catch (AiUnavailableException $e) {
            Log::info('Nexus IA: herramienta no disponible: '.$e->getMessage());

            return new ToolOutcome(['error' => 'La consulta de datos no está disponible en este momento.']);
        }
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function consultarDatos(array $args): ToolOutcome
    {
        $result = $this->data()->run($this->companyId, $this->toSpec($args));

        return new ToolOutcome([
            'tabla' => $result['table'],
            'columnas' => $result['columns'],
            'filas' => DataQueryService::readableRows($result),
            'total_filas' => count($result['rows']),
            'truncado' => $result['truncated'],
            ...($result['rows'] === [] ? ['nota' => 'Sin resultados con esos filtros. No adivines ids: para buscar por nombre usa «etiqueta_contiene» en la columna que apunta a la persona (por ejemplo employee_id). Si ya lo hiciste, revisa otra tabla relacionada.'] : []),
        ]);
    }

    /**
     * Arma el documento PDF. Las cifras de las secciones de datos y la lista de novedades
     * las pone el sistema; el modelo solo redacta los textos y elige qué consultar.
     *
     * @param  array<string, mixed>  $args
     */
    private function generarReporte(array $args): ToolOutcome
    {
        $title = $this->cleanText($args['titulo'] ?? '', 200);
        $rawSections = $args['secciones'] ?? [];

        if ($title === '' || ! is_array($rawSections) || $rawSections === []) {
            throw new InvalidToolCallException('El documento necesita «titulo» y al menos una sección.');
        }

        $sections = [];
        $empty = [];
        foreach (array_slice(array_values($rawSections), 0, ReportService::MAX_SECTIONS) as $index => $section) {
            if (! is_array($section)) {
                throw new InvalidToolCallException('La sección '.($index + 1).' no es válida.');
            }

            $number = $index + 1;
            $heading = $this->cleanText($section['titulo'] ?? '', 160) ?: 'Sección '.$number;
            $base = [
                'heading' => $heading,
                'description' => $this->cleanText($section['descripcion'] ?? '', 300) ?: null,
            ];

            $built = match ($this->sectionKind($section, $number)) {
                'texto' => $this->textSection($section, $number),
                'novedades' => $this->updatesSection($section),
                default => $this->dataSection($section),
            };

            if ($built['kind'] === 'table' && $built['rows'] === []) {
                $empty[] = $heading;
            }

            $sections[] = $base + $built;
        }

        $hasData = in_array(true, array_map(static fn (array $s): bool => $s['from_data'], $sections), true);

        $report = $this->reports->create($this->companyId, $this->userId, $this->userName, [
            'title' => $title,
            'subtitle' => $this->cleanText($args['subtitulo'] ?? '', 200) ?: null,
            'summary' => $this->cleanText($args['introduccion'] ?? '', 1500) ?: null,
            'conclusion' => $this->cleanText($args['conclusion'] ?? '', 1500) ?: null,
            'has_data' => $hasData,
            'sections' => $sections,
        ]);

        return new ToolOutcome(
            array_filter([
                'reporte_listo' => true,
                'titulo' => $report->title,
                'secciones' => array_map(static fn (array $s): array => array_filter([
                    'titulo' => $s['heading'],
                    'tipo' => $s['from_data'] ? 'datos' : ($s['kind'] === 'table' ? 'novedades' : 'texto'),
                    'filas' => $s['kind'] === 'table' ? count($s['rows']) : null,
                    'grafica' => $s['chart'] !== null ? true : null,
                ], static fn (mixed $v): bool => $v !== null), $sections),
                'graficas' => count(array_filter($sections, static fn (array $s): bool => $s['chart'] !== null)),
                'secciones_sin_registros' => $empty === [] ? null : $empty,
                'nota' => 'El PDF ya aparece como tarjeta de descarga. Di en una o dos frases qué contiene según «secciones» (si «graficas» es 0, no digas que tiene gráficas), sin enlaces ni cifras que no hayas visto.'
                    .($empty === [] ? '' : ' Menciona que algunas secciones no tienen registros.'),
            ], static fn (mixed $v): bool => $v !== null),
            artifacts: [$report->toArtifact()],
        );
    }

    /**
     * Tipo de una sección: el indicado o, si falta, el que se deduce de su contenido.
     *
     * @param  array<string, mixed>  $section
     */
    private function sectionKind(array $section, int $number): string
    {
        $kind = strtolower(trim((string) ($section['tipo'] ?? '')));
        $hasQuery = is_array($section['consulta'] ?? null);
        $hasText = $this->stringList($section['parrafos'] ?? null) !== [] || $this->stringList($section['puntos'] ?? null) !== [];

        if ($kind === '') {
            $kind = $hasQuery ? 'datos' : ($hasText ? 'texto' : '');
        }

        if (! in_array($kind, ['datos', 'texto', 'novedades'], true)) {
            throw new InvalidToolCallException("La sección {$number} necesita «tipo»: datos (con «consulta»), texto (con «parrafos» o «puntos») o novedades.");
        }

        if ($kind === 'datos' && ! $hasQuery) {
            throw new InvalidToolCallException("La sección {$number} es de datos y necesita su «consulta». Si no requiere datos de la empresa, hazla de tipo texto.");
        }

        if ($kind === 'texto' && ! $hasText) {
            throw new InvalidToolCallException("La sección {$number} es de texto y necesita «parrafos» o «puntos».");
        }

        if ($kind !== 'datos' && self::chartSpec($section) !== null) {
            throw new InvalidToolCallException("La sección {$number} no es de datos: las gráficas solo van en secciones de datos de la empresa.");
        }

        return $kind;
    }

    /**
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>
     */
    private function dataSection(array $section): array
    {
        $query = (array) $section['consulta'];
        // En un documento, un listado sin límite muestra todo lo que cabe (no solo las primeras filas).
        $query['limite'] ??= DataQueryService::MAX_ROWS;

        // El documento es de una sola empresa: la columna de empresa no aporta nada.
        $tenant = (string) config('nexus_ai.sync.tenant_column');
        $headers = $this->stringList($section['encabezados'] ?? null);
        if (is_array($query['columnas'] ?? null) && ($position = array_search($tenant, $query['columnas'], true)) !== false) {
            array_splice($query['columnas'], (int) $position, 1);
            if (count($headers) === count($query['columnas']) + 1) {
                array_splice($headers, (int) $position, 1);
                $section['encabezados'] = $headers;
            }
        }
        $result = $this->data()->run($this->companyId, $this->toSpec($query));

        // Encabezados en español propuestos por el modelo, solo si encajan con las columnas reales.
        $headers = $this->stringList($section['encabezados'] ?? null);
        $usable = count($headers) === count($result['columns']);

        return [
            'kind' => 'table',
            'from_data' => true,
            'columns' => $usable ? $headers : $result['columns'],
            'rows' => DataQueryService::readableRows($result),
            'note' => $result['truncated'] ? 'Se muestran las primeras '.count($result['rows']).' filas; hay más registros que coinciden.' : null,
            'chart' => $this->chartFor(self::chartSpec($section), $result),
        ];
    }

    /**
     * La gráfica va al nivel de la sección; si el modelo la puso dentro de «consulta»,
     * se toma de ahí en lugar de perderla.
     *
     * @param  array<string, mixed>  $section
     */
    public static function chartSpec(array $section): mixed
    {
        if (is_array($section['grafica'] ?? null)) {
            return $section['grafica'];
        }

        $query = $section['consulta'] ?? null;

        return is_array($query) && is_array($query['grafica'] ?? null) ? $query['grafica'] : null;
    }

    /**
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>
     */
    private function textSection(array $section, int $number): array
    {
        $paragraphs = array_map(fn (string $p): string => $this->cleanText($p, 2500), array_slice($this->stringList($section['parrafos'] ?? null), 0, 12));
        $bullets = array_map(fn (string $p): string => $this->cleanText($p, 600), array_slice($this->stringList($section['puntos'] ?? null), 0, 30));

        if ($paragraphs === [] && $bullets === []) {
            throw new InvalidToolCallException("La sección {$number} es de texto y necesita «parrafos» o «puntos».");
        }

        return ['kind' => 'text', 'from_data' => false, 'paragraphs' => $paragraphs, 'bullets' => $bullets, 'columns' => [], 'rows' => [], 'note' => null, 'chart' => null];
    }

    /**
     * Novedades reales de la plataforma (no las redacta el modelo).
     *
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>
     */
    private function updatesSection(array $section): array
    {
        $updates = $this->updates->latest((int) ($section['limite'] ?? 12));

        if ($updates === []) {
            throw new InvalidToolCallException('No hay un registro de novedades disponible. No generes el documento: díselo al usuario.');
        }

        return [
            'kind' => 'table',
            'from_data' => false,
            'columns' => ['Fecha', 'Tipo', 'Cambio'],
            'rows' => array_map(static fn (array $u): array => [
                $u['fecha'],
                $u['tipo'],
                mb_strtoupper(mb_substr($u['cambio'], 0, 1)).mb_substr($u['cambio'], 1),
            ], $updates),
            'note' => null,
            'chart' => null,
        ];
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn (mixed $item): string => is_scalar($item) ? trim((string) $item) : '', $value),
            static fn (string $item): bool => $item !== '',
        ));
    }

    private function cleanText(mixed $value, int $max): string
    {
        $text = is_scalar($value) ? trim((string) $value) : '';
        // Sin marcas de markdown: el PDF no las interpreta y se verían como símbolos sueltos.
        $text = (string) preg_replace(['/\*\*(.+?)\*\*/u', '/^#{1,6}\s+/mu', '/^\s*[-*•]\s+/mu'], ['$1', '', ''], $text);

        return mb_substr($text, 0, $max);
    }

    /**
     * Datos de la gráfica de una sección. Los valores salen de las filas reales; el modelo
     * solo indica qué columnas usar.
     *
     * @param  array{columns: list<string>, rows: list<list<mixed>>}  $result
     * @return array{type: string, labels: list<string>, values: list<float>}|null
     */
    private function chartFor(mixed $spec, array $result): ?array
    {
        if (! is_array($spec)) {
            return null;
        }

        $type = (string) ($spec['tipo'] ?? '');
        if (! in_array($type, ChartRenderer::TYPES, true)) {
            throw new InvalidToolCallException('La gráfica necesita «tipo»: barras, lineas, pastel o dona.');
        }

        $labelIndex = $spec['columna_etiqueta'] ?? null;
        $valueIndex = $spec['columna_valor'] ?? null;
        $columnCount = count($result['columns']);

        if (! is_int($labelIndex) || ! is_int($valueIndex) || $labelIndex === $valueIndex
            || $labelIndex < 0 || $valueIndex < 0 || $labelIndex >= $columnCount || $valueIndex >= $columnCount) {
            throw new InvalidToolCallException('La gráfica necesita «columna_etiqueta» y «columna_valor» distintas y válidas para las columnas del resultado.');
        }

        $labels = [];
        $values = [];
        foreach ($result['rows'] as $row) {
            $raw = $row[$valueIndex] ?? null;
            if (! is_numeric($raw)) {
                continue;
            }
            $labels[] = (string) ($row[$labelIndex] ?? '');
            $values[] = (float) $raw;
        }

        $valueColumn = strtolower((string) $result['columns'][$valueIndex]);
        if ($valueColumn === 'id' || str_ends_with($valueColumn, '_id')) {
            throw new InvalidToolCallException('No se grafican identificadores. Agrupa y usa una agregación (count, sum, avg) como columna de valores, o quita la gráfica.');
        }

        if ($values === []) {
            throw new InvalidToolCallException('La columna de valores no tiene números para graficar.');
        }

        if (count($values) < 2) {
            throw new InvalidToolCallException('Una gráfica con un solo valor no aporta: quita la gráfica de esa sección o agrupa por una categoría para comparar.');
        }

        $limit = in_array($type, ['pastel', 'dona'], true) ? PHP_INT_MAX : ChartRenderer::MAX_POINTS;
        if (count($values) > $limit) {
            // En pastel se agrupan el resto de las porciones en «Otros» al dibujarse.
            $labels = array_slice($labels, 0, $limit);
            $values = array_slice($values, 0, $limit);
        }

        return ['type' => $type, 'labels' => $labels, 'values' => $values];
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function novedades(array $args): ToolOutcome
    {
        $updates = $this->updates->latest((int) ($args['limite'] ?? 12));

        return new ToolOutcome($updates === []
            ? ['novedades' => [], 'nota' => 'No hay un registro de novedades disponible.']
            : ['novedades' => $updates]);
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function prepararPrenomina(array $args): ToolOutcome
    {
        $preview = $this->payroll->preview(
            $this->companyId,
            (string) ($args['inicio'] ?? ''),
            (string) ($args['fin'] ?? ''),
            isset($args['frecuencia']) ? (string) $args['frecuencia'] : null,
        );

        $title = 'Generar pre-nómina del '.date('d/m/Y', (int) strtotime($preview['start'])).' al '.date('d/m/Y', (int) strtotime($preview['end'])).' ('.$preview['frequency'].')';

        $action = $this->actions->propose($this->companyId, $this->userId, AiPendingAction::TYPE_PRENOMINA, $title, [
            'start' => $preview['start'],
            'end' => $preview['end'],
            'frequency' => $preview['frequency'],
        ]);

        $totals = $preview['totals'];

        return new ToolOutcome(
            [
                'vista_previa' => [
                    'periodo' => $preview['start'].' a '.$preview['end'],
                    'frecuencia' => $preview['frequency'],
                    'totales' => $totals,
                    'empleados' => array_slice($preview['rows'], 0, 30),
                    'avisos' => $preview['warnings'],
                ],
                'accion_pendiente' => true,
                'nota' => 'Aún NO se generó nada. El usuario debe confirmar con el botón que aparece en el chat. Resume la vista previa y pídele que confirme. Los importes quedarán en 0 porque no hay sueldos en el sistema.',
            ],
            actions: [[
                'id' => $action->id,
                'type' => AiPendingAction::TYPE_PRENOMINA,
                'title' => $title,
                'lines' => [
                    $totals['empleados'].' empleado(s) · '.$totals['por_revisar'].' por revisar',
                    $totals['retardos'].' retardo(s) · '.$totals['faltas'].' falta(s) sin justificar',
                ],
                'confirmLabel' => 'Generar pre-nómina',
            ]],
        );
    }

    /**
     * Traduce los parámetros de la herramienta al formato interno del motor de consultas.
     *
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function toSpec(array $args): array
    {
        $items = static fn (mixed $value): array => is_array($value) ? array_values(array_filter($value, 'is_array')) : [];

        return [
            'table' => $args['tabla'] ?? null,
            'columns' => is_array($args['columnas'] ?? null) ? $args['columnas'] : [],
            'filters' => array_map(static fn (array $f): array => [
                'column' => $f['columna'] ?? null,
                'op' => $f['operador'] ?? '=',
                'value' => $f['valor'] ?? null,
                'values' => $f['valores'] ?? null,
            ], $items($args['filtros'] ?? null)),
            'group_by' => array_map(static fn (array $g): array => [
                'column' => $g['columna'] ?? null,
                'bucket' => $g['periodo'] ?? '',
            ], $items($args['agrupar_por'] ?? null)),
            'aggregates' => array_map(static fn (array $a): array => [
                'fn' => $a['funcion'] ?? '',
                'column' => $a['columna'] ?? '*',
                'alias' => $a['alias'] ?? '',
            ], $items($args['agregaciones'] ?? null)),
            'order_by' => array_map(static fn (array $o): array => [
                'column' => $o['columna'] ?? '',
                'direction' => $o['direccion'] ?? 'asc',
            ], $items($args['ordenar_por'] ?? null)),
            'limit' => $args['limite'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function queryProperties(): array
    {
        $text = static fn (string $description): array => ['type' => 'STRING', 'description' => $description];

        return [
            'tabla' => $text('Nombre exacto de la tabla (ver la lista de tablas disponibles).'),
            'columnas' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'], 'description' => 'Columnas a listar. Solo cuando NO hay agregaciones.'],
            'filtros' => [
                'type' => 'ARRAY',
                'description' => 'Condiciones (todas se combinan con Y).',
                'items' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'columna' => $text('Columna a filtrar.'),
                        'operador' => $text('Uno de: =, !=, >, >=, <, <=, contiene, in, entre, es_nulo, no_es_nulo, etiqueta_contiene. «etiqueta_contiene» filtra una columna que apunta a otra tabla (p. ej. employee_id) por el NOMBRE, como "Ana".'),
                        'valor' => $text('Valor para =, !=, >, >=, <, <=, contiene y etiqueta_contiene. Fechas como AAAA-MM-DD.'),
                        'valores' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'], 'description' => 'Lista para «in»; [desde, hasta] para «entre».'],
                    ],
                    'required' => ['columna', 'operador'],
                ],
            ],
            'agrupar_por' => [
                'type' => 'ARRAY',
                'description' => 'Columnas por las que agrupar.',
                'items' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'columna' => $text('Columna de agrupación.'),
                        'periodo' => $text('Solo para columnas de fecha: day, month o year.'),
                    ],
                    'required' => ['columna'],
                ],
            ],
            'agregaciones' => [
                'type' => 'ARRAY',
                'description' => 'Totales a calcular. Sin agregaciones se listan filas.',
                'items' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'funcion' => $text('count, count_distinct, sum, avg, min o max.'),
                        'columna' => $text("Columna, o '*' solo con count."),
                        'alias' => $text('Nombre del resultado (letras, números y guion bajo). Opcional.'),
                    ],
                    'required' => ['funcion'],
                ],
            ],
            'ordenar_por' => [
                'type' => 'ARRAY',
                'description' => 'Orden del resultado. Con agregaciones usa los nombres de columnas del resultado o alias.',
                'items' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'columna' => $text('Columna o alias.'),
                        'direccion' => $text('asc o desc.'),
                    ],
                    'required' => ['columna'],
                ],
            ],
            'limite' => ['type' => 'INTEGER', 'description' => 'Máximo de filas (por defecto 50, máximo 200).'],
        ];
    }

    private function data(): DataQueryService
    {
        $this->boot();

        return $this->data ?? throw new AiUnavailableException('El esquema no está disponible.');
    }

    private function boot(): void
    {
        if ($this->data !== null) {
            return;
        }

        $catalog = SchemaCatalog::build();
        $policy = new ColumnPolicy;
        $labels = new LabelResolver($catalog, $policy);

        $this->data = new DataQueryService($catalog, $labels, $policy, new TenantRowReader);
        $this->describer = new SchemaDescriber($catalog, $policy);
    }
}
