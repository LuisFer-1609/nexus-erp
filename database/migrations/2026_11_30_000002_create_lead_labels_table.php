<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_labels', function (Blueprint $table) {
            $table->id();
            $table->integer('lead_id');
            $table->string('name', 40);
            $table->string('normalized_name', 40);
            $table->unique(['lead_id', 'normalized_name']);
            $table->foreign('lead_id')->references('id')->on('leads')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_labels');
    }
};
