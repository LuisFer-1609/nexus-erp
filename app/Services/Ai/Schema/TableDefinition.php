<?php

namespace App\Services\Ai\Schema;

final class TableDefinition
{
    /**
     * @param  list<ColumnDefinition>  $columns
     * @param  array<string, array{table: string, column: string}>  $foreignKeys  Por columna local.
     * @param  list<string>  $uniqueColumns  Columnas con índice único de una sola columna.
     */
    public function __construct(
        public readonly string $name,
        public readonly array $columns,
        public readonly ?string $primaryKey,
        public readonly array $foreignKeys,
        public readonly array $uniqueColumns,
        public readonly ?TenantPath $tenantPath,
        public readonly bool $indexable,
        public readonly ?string $reason,
    ) {}

    public function column(string $name): ?ColumnDefinition
    {
        foreach ($this->columns as $column) {
            if ($column->name === $name) {
                return $column;
            }
        }

        return null;
    }

    /**
     * Catálogo común a todas las empresas (nacionalidades, tipos de negocio…). No puede
     * apuntar a datos de una empresa: si lo hiciera, tendría un camino hacia ella.
     */
    public function isSharedCatalog(): bool
    {
        return $this->tenantPath === null && $this->primaryKey !== null && $this->reason === SchemaCatalog::GLOBAL_REASON;
    }

    public function hasColumn(string $name): bool
    {
        return $this->column($name) !== null;
    }
}
