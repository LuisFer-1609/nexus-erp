<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Cada entrada con su salida es un registro: un empleado puede tener varios en el mismo día. */
    public function up(): void
    {
        // El índice nuevo se crea antes porque la llave foránea de employee_id necesita uno.
        Schema::table('attendances', function (Blueprint $table) {
            $table->index(['employee_id', 'attendance_date'], 'ix_attendances_emp_date');
        });
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropUnique('uq_attendances_emp_date');
        });
    }

    public function down(): void
    {
        if (DB::table('attendances')->select('employee_id')->groupBy('employee_id', 'attendance_date')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Hay empleados con varios registros en un día; no se puede volver a uno por día sin perder datos.');
        }

        Schema::table('attendances', function (Blueprint $table) {
            $table->unique(['employee_id', 'attendance_date'], 'uq_attendances_emp_date');
        });
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropIndex('ix_attendances_emp_date');
        });
    }
};
