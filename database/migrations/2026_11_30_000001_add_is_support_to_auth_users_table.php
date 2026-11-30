<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Usuario de soporte: entra a cualquier empresa eligiéndola, en solo lectura. */
    public function up(): void
    {
        Schema::table('auth_users', function (Blueprint $table) {
            $table->boolean('is_support')->default(false)->after('is_platform_admin');
        });
    }

    public function down(): void
    {
        Schema::table('auth_users', function (Blueprint $table) {
            $table->dropColumn('is_support');
        });
    }
};
