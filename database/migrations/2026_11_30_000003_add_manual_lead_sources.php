<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['manual' => 'Manual', 'whatsapp' => 'WhatsApp', 'messenger' => 'Messenger'] as $code => $name) {
            if (! DB::table('lead_sources')->where('code', $code)->exists()) {
                DB::table('lead_sources')->insert(['code' => $code, 'name' => $name]);
            }
        }
    }

    public function down(): void
    {
        // Existing CRM records may reference these catalog entries.
    }
};
