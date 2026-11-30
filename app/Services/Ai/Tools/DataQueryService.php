<?php

namespace App\Services\Ai\Tools;

use App\Services\Ai\Documents\ColumnPolicy;
use App\Services\Ai\Documents\LabelResolver;
use App\Services\Ai\Documents\TenantRowReader;
use App\Services\Ai\LocalTime;
use App\Services\Ai\Schema\ColumnDefinition;
use App\Services\Ai\Schema\SchemaCatalog;
use App\Services\Ai\Schema\TableDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ejecuta consultas descritas por el modelo (tabla, filtros, agrupaciones y
 * totales) de forma segura:
 *  - El modelo nunca escribe SQL: solo describe la consulta en una estructura.
 *  - Tablas y columnas se validan contra el esquema real; las columnas
 *    sensibles (contraseñas, tokens, CURP…) no se pueden consultar.
 *  - La consulta parte de la base con el filtro de EMPRESA ya aplicado, así
 *    que es imposible leer datos de otra empresa.
 *  - Los valores van como parámetros, nunca concatenados.
 */
final class DataQueryService
{
    public const MAX_ROWS = 200;

    private const DEFAULT_ROWS = 50;

    /** @var array<string, string> */
    private const COMPARE = [
        '=' => '=', 'eq' => '=', 'igual' => '=',
        '!=' => '<>', '<>' => '<>', 'ne' => '<>', 'distinto' => '<>',
        '>' => '>', 'gt' => '>', 'mayor' => '>',
        '>=' => '>=', 'gte' => '>=', 'mayor_igual' => '>=',
        '<' => '<', 'lt' => '<', 'menor' => '<',
        '<=' => '<=', 'lte' => '<=', 'menor_igual' => '<=',
    ];

    private const AGGREGATES = ['count', 'count_distinct', 'sum', 'avg', 'min', 'max'];

    private const BUCKETS = ['day' => '%Y-%m-%d', 'month' => '%Y-%m', 'year' => '%Y'];

    public function __construct(
        private readonly SchemaCatalog $catalog,
        private readonly LabelResolver $labels,
        private readonly ColumnPolicy $policy,
        private readonly TenantRowReader $reader,
    ) {}

    /**
     * @param  array<string, mixed>  $spec
     * @return array{table: string, columns: list<string>, rows: list<list<mixed>>, truncated: bool, seconds: list<int>}
     *
     * @throws InvalidToolCallException
     */
    public function run(int $companyId, array $spec): array
    {
        $table = $this->table($spec['table'] ?? null);
        $query = $this->reader->baseQuery($table, $companyId);

        $this->applyFilters($query, $table, $spec['filters'] ?? []);

        $limit = min(self::MAX_ROWS, max(1, (int) ($spec['limit'] ?? self::DEFAULT_ROWS)));
        $groupBy = $this->parseGroupBy($table, $spec['group_by'] ?? []);
        $aggregates = $this->parseAggregates($table, $spec['aggregates'] ?? []);

        return $groupBy !== [] || $aggregates !== []
            ? $this->aggregated($query, $table, $groupBy, $aggregates, $spec['order_by'] ?? [], $limit)
            : $this->listing($query, $table, $spec['columns'] ?? [], $spec['order_by'] ?? [], $limit);
    }

    /**
     * Columna lista para SQL. Las fechas con hora se convierten de UTC a la hora local,
     * así se leen, filtran y agrupan igual que las ve el usuario.
     */
    private function columnSql(ColumnDefinition $column): string
    {
        $wrapped = DB::getQueryGrammar()->wrap('t0.'.$column->name);

        return $column->isDateTime() ? LocalTime::sql($wrapped) : $wrapped;
    }

    /**
     * ÚNICO punto del motor donde se crea SQL "crudo". Recibe solo nombres de
     * columna ya validados contra el esquema real y escapados por el grammar
     * (más funciones fijas como count/sum); nunca texto escrito por el modelo.
     *
     * @return Expression<literal-string>
     */
    private function expression(string $sql): Expression
    {
        // @phpstan-ignore-next-line argument.type
        return new Expression($sql);
    }

    private function table(mixed $name): TableDefinition
    {
        $queryable = $this->catalog->queryable();
        $name = is_string($name) ? $name : '';

        if (! isset($queryable[$name])) {
            throw new InvalidToolCallException(
                "La tabla «{$name}» no está disponible. Tablas disponibles: ".implode(', ', array_keys($queryable)).'.',
            );
        }

        return $queryable[$name];
    }

    private function column(TableDefinition $table, mixed $name): ColumnDefinition
    {
        $column = is_string($name) ? $table->column($name) : null;

        if ($column === null || ! $this->policy->isQueryable($column)) {
            $available = array_map(
                static fn (ColumnDefinition $c): string => $c->name,
                array_values(array_filter($table->columns, fn (ColumnDefinition $c): bool => $this->policy->isQueryable($c))),
            );

            throw new InvalidToolCallException(
                'La columna «'.(is_string($name) ? $name : '?')."» no existe en {$table->name} o no se puede consultar. Columnas disponibles: ".implode(', ', $available).'.'.$this->nameHint($table),
            );
        }

        return $column;
    }

    private function applyFilters(Builder $query, TableDefinition $table, mixed $filters): void
    {
        if (! is_array($filters)) {
            return;
        }

        foreach (array_slice($filters, 0, 12) as $filter) {
            if (! is_array($filter)) {
                continue;
            }

            $column = $this->column($table, $filter['column'] ?? null);
            $operator = strtolower(trim((string) ($filter['op'] ?? '=')));
            $filter = $this->internalValues($table, $column, $filter);
            // Una columna que apunta a otra tabla se puede filtrar por nombre («Jorge Hernández») con cualquier operador de igualdad.
            if ($this->isNameFilter($table, $column, $filter, $operator)) {
                $this->labelFilter($query, $table, $column, $operator === 'in' || $operator === 'en'
                    ? $this->list($filter['values'] ?? null, $operator, 100)
                    : [$this->scalar($filter['value'] ?? null, $operator)]);

                continue;
            }

            $expression = $column->isDateTime() ? $this->expression($this->columnSql($column)) : 't0.'.$column->name;

            // Una fecha sin hora contra una columna con hora compara el día completo (en hora local).
            if ($column->isDateTime() && $this->isDateOnlyFilter($filter, $operator)) {
                $expression = $this->expression('DATE('.$this->columnSql($column).')');
            }

            if (isset(self::COMPARE[$operator])) {
                $query->where($expression, self::COMPARE[$operator], $this->scalar($filter['value'] ?? null, $operator));

                continue;
            }

            match ($operator) {
                'contiene', 'like' => $query->where(
                    $expression,
                    'like',
                    '%'.addcslashes($this->scalar($filter['value'] ?? null, $operator), '%_\\').'%',
                ),
                'in', 'en' => $query->whereIn($expression, $this->list($filter['values'] ?? null, $operator, 100)),
                'entre', 'between' => $query->whereBetween($expression, $this->between($filter['values'] ?? null)),
                'es_nulo', 'is_null' => $query->whereNull($expression),
                'no_es_nulo', 'not_null' => $query->whereNotNull($expression),
                'etiqueta_contiene', 'label_like' => $this->labelFilter($query, $table, $column, [$this->scalar($filter['value'] ?? null, $operator)]),
                default => throw new InvalidToolCallException(
                    "Operador «{$operator}» no válido. Usa: =, !=, >, >=, <, <=, contiene, in, entre, es_nulo, no_es_nulo, etiqueta_contiene.",
                ),
            };
        }
    }

    /** @param  array<string, mixed>  $filter */
    private function isDateOnlyFilter(array $filter, string $operator): bool
    {
        $isDate = static fn (mixed $v): bool => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($v)) === 1;

        if (isset(self::COMPARE[$operator])) {
            return $isDate($filter['value'] ?? null);
        }

        if (in_array($operator, ['entre', 'between', 'in', 'en'], true) && is_array($filter['values'] ?? null) && $filter['values'] !== []) {
            return count(array_filter($filter['values'], $isDate)) === count($filter['values']);
        }

        return false;
    }

    /**
     * Filtra una llave foránea por el NOMBRE de lo que referencia (p. ej. el
     * empleado "Ana"), sin que el modelo tenga que conocer los ids.
     */
    /** @param  list<string>  $texts */
    private function labelFilter(Builder $query, TableDefinition $table, ColumnDefinition $column, array $texts): void
    {
        $foreign = $table->foreignKeys[$column->name] ?? null;
        if ($foreign === null) {
            throw new InvalidToolCallException("«etiqueta_contiene» solo sirve con columnas que apuntan a otra tabla (como employee_id o lead_stage_id); «{$column->name}» no lo hace.");
        }

        $ids = [];
        foreach ($this->labels->labels($foreign['table']) as $id => $label) {
            foreach ($texts as $text) {
                if (self::matchesName($label, $text)) {
                    $ids[] = $id;
                    break;
                }
            }
        }

        $ids === []
            ? $query->whereRaw('1 = 0')
            : $query->whereIn('t0.'.$column->name, array_slice($ids, 0, 500));
    }

    /** @return array<string, string> */
    private function valueLabels(TableDefinition $table, ColumnDefinition $column): array
    {
        return (array) (config('nexus_ai.sync.value_labels')[$table->name.'.'.$column->name] ?? []);
    }

    /**
     * Un filtro por «Retardo» se busca con su valor interno («late»).
     *
     * @param  array<string, mixed>  $filter
     * @return array<string, mixed>
     */
    private function internalValues(TableDefinition $table, ColumnDefinition $column, array $filter): array
    {
        $codes = array_change_key_case(array_flip($this->valueLabels($table, $column)));
        $toCode = static fn (mixed $v): mixed => is_string($v) ? ($codes[Str::lower(trim($v))] ?? $v) : $v;

        if ($codes !== []) {
            $filter['value'] = $toCode($filter['value'] ?? null);
            $filter['values'] = is_array($filter['values'] ?? null) ? array_map($toCode, $filter['values']) : null;
        }

        return $filter;
    }

    /** @param  array<string, mixed>  $filter */
    private function isNameFilter(TableDefinition $table, ColumnDefinition $column, array $filter, string $operator): bool
    {
        if (! isset($table->foreignKeys[$column->name]) || ! in_array($operator, ['=', 'contiene', 'like', 'in', 'en'], true)) {
            return false;
        }

        $values = in_array($operator, ['in', 'en'], true) ? (array) ($filter['values'] ?? []) : [$filter['value'] ?? null];

        return array_filter($values, static fn (mixed $v): bool => is_string($v) && trim($v) !== '' && ! is_numeric($v)) !== [];
    }

    /** Todas las palabras del texto aparecen en el nombre, sin importar acentos, mayúsculas ni orden. */
    private static function matchesName(string $label, string $text): bool
    {
        $plain = static fn (string $s): string => Str::lower(Str::ascii($s));
        $label = $plain($label);
        $words = preg_split('/\s+/', trim($plain($text)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return $words !== [] && array_filter($words, static fn (string $w): bool => ! str_contains($label, $w)) === [];
    }

    /** Columnas por las que se puede buscar a una persona o catálogo por su nombre. */
    private function nameHint(TableDefinition $table): string
    {
        $foreign = array_keys($table->foreignKeys);

        return $foreign === [] ? '' : ' Para buscar por nombre filtra con «etiqueta_contiene» en: '.implode(', ', $foreign).'.';
    }

    private function scalar(mixed $value, string $operator): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (! is_scalar($value) || (string) $value === '') {
            throw new InvalidToolCallException("El operador «{$operator}» necesita un «value».");
        }

        return (string) $value;
    }

    /**
     * @return list<string>
     */
    private function list(mixed $values, string $operator, int $max): array
    {
        if (! is_array($values) || $values === []) {
            throw new InvalidToolCallException("El operador «{$operator}» necesita «values» con una lista.");
        }

        return array_map(fn (mixed $v): string => $this->scalar($v, $operator), array_slice(array_values($values), 0, $max));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function between(mixed $values): array
    {
        $list = $this->list($values, 'entre', 2);
        if (count($list) !== 2) {
            throw new InvalidToolCallException('«entre» necesita exactamente dos valores en «values»: [desde, hasta].');
        }

        return [$list[0], $list[1]];
    }

    /**
     * @return list<array{expr: string, alias: string, column: ColumnDefinition, bucketed: bool}>
     */
    private function parseGroupBy(TableDefinition $table, mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $grammar = DB::getQueryGrammar();
        $parsed = [];

        foreach (array_slice($items, 0, 3) as $item) {
            $name = is_array($item) ? ($item['column'] ?? null) : $item;
            $column = $this->column($table, $name);
            $bucket = is_array($item) ? strtolower((string) ($item['bucket'] ?? '')) : '';

            if ($bucket !== '') {
                if (! isset(self::BUCKETS[$bucket]) || ! $column->isDate()) {
                    throw new InvalidToolCallException('«bucket» solo admite day, month o year y solo con columnas de fecha.');
                }

                $parsed[] = [
                    'expr' => 'DATE_FORMAT('.$this->columnSql($column).", '".self::BUCKETS[$bucket]."')",
                    'alias' => $column->name.'_'.$bucket,
                    'column' => $column,
                    'bucketed' => true,
                ];

                continue;
            }

            $parsed[] = ['expr' => $this->columnSql($column), 'alias' => $column->name, 'column' => $column, 'bucketed' => false];
        }

        return $parsed;
    }

    /**
     * @return list<array{sql: string, alias: string, seconds: bool}>
     */
    private function parseAggregates(TableDefinition $table, mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $grammar = DB::getQueryGrammar();
        $parsed = [];

        foreach (array_slice($items, 0, 6) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $function = strtolower((string) ($item['fn'] ?? ''));
            if (! in_array($function, self::AGGREGATES, true)) {
                throw new InvalidToolCallException('Función de agregación no válida. Usa: '.implode(', ', self::AGGREGATES).'.');
            }

            $columnName = (string) ($item['column'] ?? '*');

            if ($columnName === '*') {
                if ($function !== 'count') {
                    throw new InvalidToolCallException("«{$function}» necesita una columna; solo count admite «*».");
                }
                $sql = 'count(*)';
                $default = 'total';
            } else {
                $column = $this->column($table, $columnName);
                if (in_array($function, ['sum', 'avg'], true) && ! $column->isNumber()) {
                    throw new InvalidToolCallException("«{$function}» solo se puede usar con columnas numéricas; «{$columnName}» no lo es.");
                }
                $wrapped = $this->columnSql($column);
                $sql = $function === 'count_distinct' ? "count(distinct {$wrapped})" : "{$function}({$wrapped})";
                $default = $function.'_'.$column->name;
            }

            $alias = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($item['alias'] ?? ''))) ?: $default;
            $parsed[] = [
                'sql' => $sql,
                'alias' => mb_substr($alias, 0, 40),
                // La suma o el promedio de una duración sigue siendo una duración; contarla, no.
                'seconds' => str_ends_with($columnName, '_seconds') && in_array($function, ['sum', 'avg', 'min', 'max'], true),
            ];
        }

        return $parsed;
    }

    /**
     * @param  list<array{expr: string, alias: string, column: ColumnDefinition, bucketed: bool}>  $groupBy
     * @param  list<array{sql: string, alias: string, seconds: bool}>  $aggregates
     * @return array{table: string, columns: list<string>, rows: list<list<mixed>>, truncated: bool, seconds: list<int>}
     */
    private function aggregated(Builder $query, TableDefinition $table, array $groupBy, array $aggregates, mixed $orderBy, int $limit): array
    {
        $grammar = DB::getQueryGrammar();

        if ($aggregates === []) {
            $aggregates = [['sql' => 'count(*)', 'alias' => 'total', 'seconds' => false]];
        }

        $query->select([]);
        $aliases = [];

        foreach ($groupBy as $group) {
            $query->addSelect($this->expression($group['expr'].' as '.$grammar->wrap($group['alias'])));
            $query->groupBy($this->expression($grammar->wrap($group['alias'])));
            $aliases[] = $group['alias'];
        }
        foreach ($aggregates as $aggregate) {
            $query->addSelect($this->expression($aggregate['sql'].' as '.$grammar->wrap($aggregate['alias'])));
            $aliases[] = $aggregate['alias'];
        }

        $ordered = false;
        if (is_array($orderBy)) {
            foreach (array_slice($orderBy, 0, 3) as $order) {
                $name = is_array($order) ? (string) ($order['column'] ?? '') : (string) $order;
                if (! in_array($name, $aliases, true)) {
                    throw new InvalidToolCallException('«order_by» debe usar una columna del resultado: '.implode(', ', $aliases).'.');
                }
                $direction = is_array($order) && strtolower((string) ($order['direction'] ?? '')) === 'desc' ? 'desc' : 'asc';
                $query->orderBy($this->expression($grammar->wrap($name)), $direction);
                $ordered = true;
            }
        }

        if (! $ordered) {
            // Por defecto: las fechas en orden cronológico y, si no, lo más grande primero.
            $firstGroup = $groupBy[0] ?? null;
            if ($firstGroup !== null && ($firstGroup['bucketed'] || $firstGroup['column']->isDate())) {
                $query->orderBy($this->expression($grammar->wrap($firstGroup['alias'])), 'asc');
            } else {
                $query->orderBy($this->expression($grammar->wrap($aggregates[0]['alias'])), 'desc');
            }
        }

        $rows = $query->limit($limit + 1)->get()->map(static fn (object $row): array => (array) $row)->all();
        $truncated = count($rows) > $limit;

        $output = [];
        foreach (array_slice($rows, 0, $limit) as $row) {
            $line = [];
            foreach ($groupBy as $group) {
                $line[] = $this->display($table, $group['column'], $row[$group['alias']] ?? null, ! $group['bucketed']);
            }
            foreach ($aggregates as $aggregate) {
                $line[] = $this->number($row[$aggregate['alias']] ?? null);
            }
            $output[] = $line;
        }

        $seconds = [];
        foreach (array_values($aggregates) as $i => $aggregate) {
            if ($aggregate['seconds']) {
                $seconds[] = count($groupBy) + $i;
            }
        }

        return ['table' => $table->name, 'columns' => $aliases, 'rows' => $output, 'truncated' => $truncated, 'seconds' => $seconds];
    }

    /**
     * @return array{table: string, columns: list<string>, rows: list<list<mixed>>, truncated: bool, seconds: list<int>}
     */
    private function listing(Builder $query, TableDefinition $table, mixed $requested, mixed $orderBy, int $limit): array
    {
        $grammar = DB::getQueryGrammar();

        $columns = [];
        if (is_array($requested) && $requested !== []) {
            foreach (array_slice($requested, 0, 15) as $name) {
                $columns[] = $this->column($table, $name);
            }
        } else {
            foreach ($table->columns as $column) {
                if (! $column->isPrimary && ! self::isAudit($column->name) && $column->name !== (string) config('nexus_ai.sync.tenant_column')
                    && $this->policy->isQueryable($column) && count($columns) < 14) {
                    $columns[] = $column;
                }
            }
        }

        $query->select([]);
        foreach ($columns as $column) {
            $query->addSelect($this->expression($this->columnSql($column).' as '.$grammar->wrap($column->name)));
        }

        $ordered = false;
        if (is_array($orderBy)) {
            foreach (array_slice($orderBy, 0, 3) as $order) {
                $column = $this->column($table, is_array($order) ? ($order['column'] ?? null) : $order);
                $direction = is_array($order) && strtolower((string) ($order['direction'] ?? '')) === 'desc' ? 'desc' : 'asc';
                $query->orderBy('t0.'.$column->name, $direction);
                $ordered = true;
            }
        }
        if (! $ordered && $table->primaryKey !== null) {
            $query->orderBy('t0.'.$table->primaryKey);
        }

        $rows = $query->limit($limit + 1)->get()->map(static fn (object $row): array => (array) $row)->all();
        $truncated = count($rows) > $limit;

        $output = [];
        foreach (array_slice($rows, 0, $limit) as $row) {
            $line = [];
            foreach ($columns as $column) {
                $line[] = $this->display($table, $column, $row[$column->name] ?? null, true);
            }
            $output[] = $line;
        }

        return [
            'table' => $table->name,
            'columns' => array_map(static fn (ColumnDefinition $c): string => $c->name, $columns),
            'rows' => $output,
            'truncated' => $truncated,
            'seconds' => array_keys(array_filter($columns, static fn (ColumnDefinition $c): bool => str_ends_with($c->name, '_seconds'))),
        ];
    }

    /** Columnas de control (fechas de alta y cambios, quién los hizo): no se listan si no se piden. */
    private static function isAudit(string $name): bool
    {
        return preg_match('/^(created|updated|deleted)_(at|user_id)$/', $name) === 1;
    }

    /** Valor legible: nombres en lugar de ids de llaves foráneas y sí/no en booleanos. */
    private function display(TableDefinition $table, ColumnDefinition $column, mixed $value, bool $resolveLabels): mixed
    {
        if ($value === null) {
            return null;
        }

        $label = is_string($value) ? ($this->valueLabels($table, $column)[$value] ?? null) : null;
        if ($label !== null) {
            return $label;
        }

        if ($column->isBoolean()) {
            return (string) $value === '1' ? 'sí' : 'no';
        }

        $foreign = $table->foreignKeys[$column->name] ?? null;
        if ($resolveLabels && $foreign !== null) {
            return $this->labels->label($foreign['table'], (string) $value) ?? (string) $value;
        }

        return $this->number($value);
    }

    private function number(mixed $value): mixed
    {
        if (is_string($value) && preg_match('/^-?\d+\.\d+$/', $value) === 1) {
            return rtrim(rtrim($value, '0'), '.');
        }

        return $value;
    }

    /**
     * Filas con las duraciones escritas («1 h 20 min 5 s»), para leerlas sin hacer cuentas.
     *
     * @param  array{rows: list<list<mixed>>, seconds: list<int>}  $result
     * @return list<list<mixed>>
     */
    public static function readableRows(array $result): array
    {
        return array_map(static function (array $row) use ($result): array {
            foreach ($result['seconds'] as $index) {
                if (is_numeric($row[$index] ?? null)) {
                    $row[$index] = self::duration((int) round((float) $row[$index]));
                }
            }

            return $row;
        }, $result['rows']);
    }

    private static function duration(int $seconds): string
    {
        $parts = [];
        foreach ([[intdiv($seconds, 3600), 'h'], [intdiv($seconds % 3600, 60), 'min'], [$seconds % 60, 's']] as [$amount, $unit]) {
            if ($amount > 0) {
                $parts[] = "{$amount} {$unit}";
            }
        }

        return $parts === [] ? '0 s' : implode(' ', $parts);
    }
}
