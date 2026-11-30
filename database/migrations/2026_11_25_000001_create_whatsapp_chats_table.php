<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nexus en otros chats de WhatsApp: el dueño decide si se puede invocar fuera de
     * su chat «Mensaje para mí» y qué chats pueden consultar datos de la empresa.
     */
    public function up(): void
    {
        Schema::table('whatsapp_links', function (Blueprint $table) {
            $table->boolean('invocation_enabled')->default(false)->after('conversation_id');
        });

        Schema::create('whatsapp_chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('auth_users')->cascadeOnDelete();
            $table->string('jid', 120);
            $table->string('type', 10);
            $table->string('name', 120)->nullable();
            $table->boolean('authorized')->default(false);
            $table->timestamp('authorized_at')->nullable();
            $table->uuid('conversation_id')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'jid'], 'ux_whatsapp_chats_user_jid');
            $table->foreign('conversation_id', 'fk_whatsapp_chats_conversation')
                ->references('id')->on('nexus_chats')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_chats');

        Schema::table('whatsapp_links', function (Blueprint $table) {
            $table->dropColumn('invocation_enabled');
        });
    }
};
