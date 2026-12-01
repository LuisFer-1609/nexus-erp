<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employees')) {
            return;
        }

        Schema::table('employees', function (Blueprint $table): void {
            if (! Schema::hasColumn('employees', 'daily_salary')) {
                $table->decimal('daily_salary', 10, 2)->default(500.00)->after('hire_date');
            }

            if (! Schema::hasColumn('employees', 'overtime_rate')) {
                $table->decimal('overtime_rate', 10, 2)->nullable()->after('daily_salary');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('employees')) {
            return;
        }

        Schema::table('employees', function (Blueprint $table): void {
            $columns = array_values(array_filter(
                ['overtime_rate', 'daily_salary'],
                static fn (string $column): bool => Schema::hasColumn('employees', $column),
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
