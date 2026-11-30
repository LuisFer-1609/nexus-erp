<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('time_checks', function (Blueprint $table) {
            $table->id();
            $table->integer('company_id')->nullable();
            $table->foreignId('user_id')->constrained('auth_users')->cascadeOnDelete();
            $table->boolean('is_entry');
            $table->dateTime('checked_at');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_meters', 8, 2)->nullable();
            $table->boolean('within_margin')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'checked_at'], 'ix_time_checks_user_checked_at');
            $table->index(['company_id', 'checked_at'], 'ix_time_checks_company_checked_at');

            if (Schema::getConnection()->getDriverName() !== 'sqlite') {
                $table->foreign('company_id', 'fk_time_checks_company')
                    ->references('id')->on('companies')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_checks');
    }
};
