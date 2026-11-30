<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tiempo trabajado (en segundos, exacto) y salida anticipada (en minutos) de cada día. */
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->integer('worked_seconds')->default(0)->after('overtime_hours');
            $table->integer('early_leave_minutes')->default(0)->after('worked_seconds');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn(['worked_seconds', 'early_leave_minutes']);
        });
    }
};
