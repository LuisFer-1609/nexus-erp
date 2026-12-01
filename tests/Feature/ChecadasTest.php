<?php

use App\Models\Nexus\Area;
use App\Models\Nexus\Attendance;
use App\Models\Nexus\Employee;
use App\Models\Nexus\Nationality;
use App\Models\Nexus\PayrollFrequency;
use App\Models\Nexus\Position;
use App\Models\Nexus\User as NexusUser;
use App\Models\Nexus\WorkSchedule;
use App\Models\TimeCheck;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

$requiresMysql = fn (): bool => ! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

/** Cuenta de la empresa 1 con rol y, si se indica, vinculada a un empleado. */
function checadasAccount(?int $employeeId = null): User
{
    $user = User::factory()->create();
    $user->forceFill([
        User::COMPANY_ID => 1,
        'role_id' => DB::table('roles')->where('name', 'Administrador')->value('id'),
        User::EMPLOYEE_ID => $employeeId,
    ])->save();

    return $user->fresh();
}

/** Empleado activo de la empresa 1, necesario para poder checar. */
function checadasEmployee(): Employee
{
    $nexusUser = NexusUser::query()->create([
        NexusUser::COMPANY_ID => 1,
        NexusUser::ROLE_ID => 4,
        NexusUser::NICKNAME => 'checadas.base',
        NexusUser::NAME => 'Empleado',
        NexusUser::PASSWD => Hash::make('secret'),
        NexusUser::IS_ACTIVE => true,
        NexusUser::IS_ADMIN => false,
    ]);

    return Employee::query()->create([
        Employee::ID_USER => $nexusUser->id,
        Employee::NATIONALITY_ID => Nationality::query()->firstOrFail()->id,
        Employee::PAYROLL_FREQUENCY_ID => PayrollFrequency::query()->firstOrFail()->id,
        Employee::AREA_ID => Area::query()->where(Area::COMPANY_ID, 1)->firstOrFail()->id,
        Employee::POSITION_ID => Position::query()->where(Position::COMPANY_ID, 1)->firstOrFail()->id,
        Employee::CODE => 'EMP-BASE',
        Employee::STATUS => 'activo',
    ]);
}

test('si no hay checadas previas la primera se marca como entrada y las siguientes alternan el booleano', function () {
    $user = checadasAccount(checadasEmployee()->id);
    $this->actingAs($user);

    // 1. Primera checada -> Entrada (is_entry = true), dentro de 20m
    $this->post(route('checadas.store'), [
        'latitude' => 25.5428123,
        'longitude' => -103.4067891,
        'accuracy_meters' => 12.5,
    ])->assertRedirect();

    $first = TimeCheck::query()->where('user_id', $user->id)->firstOrFail();
    expect($first->is_entry)->toBeTrue()
        ->and($first->within_margin)->toBeTrue()
        ->and($first->latitude)->toBe(25.5428123)
        ->and($first->longitude)->toBe(-103.4067891);

    // 2. Segunda checada -> Salida (is_entry = false), margen > 20m
    $this->post(route('checadas.store'), [
        'latitude' => 25.5429000,
        'longitude' => -103.4068000,
        'accuracy_meters' => 35.0,
    ])->assertRedirect();

    $second = TimeCheck::query()->where('user_id', $user->id)->orderByDesc('id')->firstOrFail();
    expect($second->is_entry)->toBeFalse()
        ->and($second->within_margin)->toBeFalse();

    // 3. Tercera checada -> Entrada (is_entry = true)
    $this->post(route('checadas.store'), [
        'latitude' => 25.5430000,
        'longitude' => -103.4069000,
        'accuracy_meters' => 8.0,
    ])->assertRedirect();

    $third = TimeCheck::query()->where('user_id', $user->id)->orderByDesc('id')->firstOrFail();
    expect($third->is_entry)->toBeTrue()
        ->and($third->within_margin)->toBeTrue();
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('la vista de checadas y el acceso directo del dashboard reflejan el siguiente estado', function () {
    $user = checadasAccount(checadasEmployee()->id);
    $this->actingAs($user);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('timeCheckShortcut.nextIsEntry', true)
            ->where('timeCheckShortcut.lastCheck', null));

    $this->post(route('checadas.store'), [
        'latitude' => 25.5428,
        'longitude' => -103.4067,
        'accuracy_meters' => 15,
    ])->assertRedirect();

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('timeCheckShortcut.nextIsEntry', false)
            ->where('timeCheckShortcut.lastCheck.is_entry', true));

    $this->get(route('checadas.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Checadas')
            ->where('nextIsEntry', false)
            ->has('checks', 1));
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('vincular empleado registra entrada y salida en attendances con retardos y horas extra para la ia', function () {
    $tz = (string) config('nexus_ai.report_timezone', 'America/Mexico_City');
    $monday = CarbonImmutable::parse('2026-11-30 09:20:00', $tz);
    $this->travelTo($monday->utc());

    $nexusUser = NexusUser::query()->create([
        NexusUser::COMPANY_ID => 1,
        NexusUser::ROLE_ID => 4,
        NexusUser::NICKNAME => 'checador.test',
        NexusUser::NAME => 'Sofía',
        NexusUser::LAST_NAME => 'Prueba',
        NexusUser::PASSWD => Hash::make('secret'),
        NexusUser::IS_ACTIVE => true,
        NexusUser::IS_ADMIN => false,
    ]);

    $employee = Employee::query()->create([
        Employee::ID_USER => $nexusUser->id,
        Employee::NATIONALITY_ID => Nationality::query()->firstOrFail()->id,
        Employee::PAYROLL_FREQUENCY_ID => PayrollFrequency::query()->firstOrFail()->id,
        Employee::AREA_ID => Area::query()->where(Area::COMPANY_ID, 1)->firstOrFail()->id,
        Employee::POSITION_ID => Position::query()->where(Position::COMPANY_ID, 1)->firstOrFail()->id,
        Employee::CODE => 'EMP-CHK1',
        Employee::STATUS => 'activo',
    ]);

    WorkSchedule::query()->create([
        WorkSchedule::EMPLOYEE_ID => $employee->id,
        WorkSchedule::WEEKDAY => 1,
        WorkSchedule::CHECK_IN_TIME => '09:00:00',
        WorkSchedule::CHECK_OUT_TIME => '18:00:00',
        WorkSchedule::IS_REST_DAY => false,
        WorkSchedule::VALID_FROM => '2026-11-01',
    ]);

    $user = checadasAccount();
    $this->actingAs($user);

    $this->post(route('checadas.link-employee'), [
        'user_id' => $user->id,
        'employee_id' => $employee->id,
    ])->assertRedirect();

    expect($user->fresh()?->employee_id)->toBe($employee->id);

    // En la aplicación cada petición vuelve a cargar al usuario; aquí se hace a mano.
    $this->actingAs($user->fresh());

    // Entrada a las 09:20 -> 20 min de retardo
    $this->post(route('checadas.store'), [
        'latitude' => 25.5428,
        'longitude' => -103.4067,
        'accuracy_meters' => 10,
    ])->assertRedirect();

    $attendance = Attendance::query()
        ->where(Attendance::EMPLOYEE_ID, $employee->id)
        ->whereDate(Attendance::ATTENDANCE_DATE, '2026-11-30')
        ->firstOrFail();

    expect($attendance->check_in)->toBe('09:20:00')
        ->and($attendance->late_minutes)->toBe(20)
        ->and($attendance->status)->toBe('late');

    // Salida a las 19:30 -> 1.50 horas extra
    $this->travelTo($monday->setTime(19, 30, 0)->utc());

    $this->post(route('checadas.store'), [
        'latitude' => 25.5428,
        'longitude' => -103.4067,
        'accuracy_meters' => 10,
    ])->assertRedirect();

    $attendance->refresh();
    expect($attendance->check_out)->toBe('19:30:00')
        ->and((float) $attendance->overtime_hours)->toBe(1.5)
        ->and($attendance->late_minutes)->toBe(20);
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');
