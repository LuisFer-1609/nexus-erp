<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Conversación de Nexus en la que se guarda lo que el usuario escribe por WhatsApp.
     */
    public function up(): void
    {
        Schema::table('whatsapp_links', function (Blueprint $table) {
            $table->uuid('conversation_id')->nullable()->after('phone');
            $table->foreign('conversation_id', 'fk_whatsapp_links_conversation')
                ->references('id')->on('nexus_chats')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_links', function (Blueprint $table) {
            $table->dropForeign('fk_whatsapp_links_conversation');
            $table->dropColumn('conversation_id');
        });
    }
};
