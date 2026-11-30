<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auth_users', function (Blueprint $table) {
            $table->integer('employee_id')->nullable()->after('company_id')->index('ix_auth_users_employee');
        });

        Schema::table('time_checks', function (Blueprint $table) {
            $table->integer('employee_id')->nullable()->after('user_id')->index('ix_time_checks_employee');
            $table->integer('attendance_id')->nullable()->after('employee_id')->index('ix_time_checks_attendance');
        });

        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            Schema::table('auth_users', function (Blueprint $table) {
                $table->foreign('employee_id', 'fk_auth_users_employee')
                    ->references('id')->on('employees')->nullOnDelete();
            });

            Schema::table('time_checks', function (Blueprint $table) {
                $table->foreign('employee_id', 'fk_time_checks_employee')
                    ->references('id')->on('employees')->nullOnDelete();
                $table->foreign('attendance_id', 'fk_time_checks_attendance')
                    ->references('id')->on('attendances')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('time_checks', function (Blueprint $table) {
            if (Schema::getConnection()->getDriverName() !== 'sqlite') {
                $table->dropForeign('fk_time_checks_attendance');
                $table->dropForeign('fk_time_checks_employee');
            }
            $table->dropIndex('ix_time_checks_attendance');
            $table->dropIndex('ix_time_checks_employee');
            $table->dropColumn(['employee_id', 'attendance_id']);
        });

        Schema::table('auth_users', function (Blueprint $table) {
            if (Schema::getConnection()->getDriverName() !== 'sqlite') {
                $table->dropForeign('fk_auth_users_employee');
            }
            $table->dropIndex('ix_auth_users_employee');
            $table->dropColumn('employee_id');
        });
    }
};
