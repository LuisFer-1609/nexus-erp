<?php

use App\Support\Rfc;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * El RFC identifica a la empresa en el inicio de sesión, así que no se puede repetir.
     * Los RFC vacíos o genéricos pasan a NULL: hay que capturar el real en el panel de administración.
     */
    public function up(): void
    {
        $rfcs = DB::table('companies')->whereNotNull('rfc')->pluck('rfc', 'id')
            ->map(function (string $rfc): ?string {
                $rfc = Rfc::normalize($rfc);

                return $rfc === '' || in_array($rfc, Rfc::GENERIC, true) ? null : $rfc;
            });

        // Se comprueba antes de escribir para no dejar los datos a medias.
        $duplicated = $rfcs->filter()->duplicates()->unique();
        if ($duplicated->isNotEmpty()) {
            throw new RuntimeException('Hay empresas con el mismo RFC; corrígelas antes de migrar: '.$duplicated->implode(', '));
        }

        foreach ($rfcs as $id => $rfc) {
            DB::table('companies')->where('id', $id)->update(['rfc' => $rfc]);
        }

        Schema::table('companies', function (Blueprint $table) {
            $table->unique('rfc', 'uq_companies_rfc');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropUnique('uq_companies_rfc');
        });
    }
};
