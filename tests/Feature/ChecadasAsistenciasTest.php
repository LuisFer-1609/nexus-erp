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
use App\Services\Ai\Payroll\PreNominaService;
use App\Services\EmployeeService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Support\SessionKey;

$requiresMysql = fn (): bool => ! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

/** Usuario del ERP de la empresa 1 y, si se pide, su empleado. */
function erpUser(string $name, bool $withEmployee = true): array
{
    $nexusUser = NexusUser::query()->create([
        NexusUser::COMPANY_ID => 1, NexusUser::ROLE_ID => 4, NexusUser::NICKNAME => Str::slug($name, '.'),
        NexusUser::NAME => $name, NexusUser::PASSWD => Hash::make('secret'), NexusUser::IS_ACTIVE => true, NexusUser::IS_ADMIN => false,
    ]);

    $employee = $withEmployee ? Employee::query()->create([
        Employee::ID_USER => $nexusUser->id,
        Employee::NATIONALITY_ID => Nationality::query()->firstOrFail()->id,
        Employee::PAYROLL_FREQUENCY_ID => PayrollFrequency::query()->firstOrFail()->id,
        Employee::AREA_ID => Area::query()->where(Area::COMPANY_ID, 1)->firstOrFail()->id,
        Employee::POSITION_ID => Position::query()->where(Position::COMPANY_ID, 1)->firstOrFail()->id,
        Employee::CODE => 'EMP-'.Str::upper(Str::random(5)),
        Employee::STATUS => 'activo',
    ]) : null;

    return [$nexusUser, $employee];
}

/** Cuenta de inicio de sesión de la empresa 1, con rol, opcionalmente ligada a un usuario del ERP. */
function companyAccount(string $name, ?int $erpUserId = null, string $role = 'Administrador'): User
{
    $user = User::factory()->create(['name' => $name]);
    $user->forceFill([
        'company_id' => 1,
        'role_id' => DB::table('roles')->where('name', $role)->value('id'),
        'erp_user_id' => $erpUserId,
    ])->save();

    return $user->fresh();
}

function checar($test)
{
    return $test->post(route('checadas.store'), ['latitude' => 25.5428, 'longitude' => -103.4067, 'accuracy_meters' => 10]);
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 09:05:00', 'America/Mexico_City')->utc());
});

test('si la cuenta tiene un empleado por su usuario del ERP, la checada pasa sola a Asistencias', function () {
    [$nexusUser, $employee] = erpUser('Ana Checadora');
    $user = companyAccount('Otro Nombre', $nexusUser->id);

    $this->actingAs($user);
    checar($this)->assertRedirect();

    $attendance = Attendance::query()->where(Attendance::EMPLOYEE_ID, $employee->id)->firstOrFail();
    expect($attendance->check_in)->toBe('09:05:00')
        ->and($attendance->attendance_date->toDateString())->toBe('2026-11-30')
        ->and($user->fresh()->employee_id)->toBe($employee->id)
        ->and(TimeCheck::query()->where('user_id', $user->id)->value('attendance_id'))->toBe($attendance->id);
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('sin empleado vinculado no se puede checar', function () {
    erpUser('Sin Cuenta Igual');
    $user = companyAccount('Sin Empleado Cuenta');

    $this->actingAs($user);
    checar($this)->assertRedirect();

    expect(TimeCheck::query()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(session(SessionKey::FLASH_DATA)['toast']['type'])->toBe('error')
        ->and(session(SessionKey::FLASH_DATA)['toast']['message'])->toContain('no está vinculada a un empleado');

    $this->get(route('checadas.index'))->assertOk()->assertInertia(fn ($page) => $page->where('linkedEmployee', null)->where('canManageLinks', true));
    $this->get(route('dashboard'))->assertOk()->assertInertia(fn ($page) => $page->where('timeCheckShortcut.linked', false));
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('el usuario común no puede vincularse ni ver la lista de empleados', function () {
    [, $employee] = erpUser('Empleado Ajeno');
    $user = companyAccount('Marketing Cuenta', role: 'Marketing');
    $this->actingAs($user);

    $this->post(route('checadas.link-employee'), ['user_id' => $user->id, 'employee_id' => $employee->id])->assertForbidden();
    expect($user->fresh()->employee_id)->toBeNull();

    $this->get(route('checadas.index'))->assertOk()->assertInertia(fn ($page) => $page
        ->where('canManageLinks', false)->where('availableEmployees', [])->where('accounts', []));
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('RH vincula una cuenta con un empleado y sus checadas anteriores pasan a Asistencias', function () {
    [, $employee] = erpUser('Luis Retroactivo');
    $worker = companyAccount('Trabajador', role: 'Marketing');
    foreach (['2026-11-30 15:05:00' => true, '2026-12-01 00:10:00' => false] as $at => $isEntry) {
        TimeCheck::query()->create(['company_id' => 1, 'user_id' => $worker->id, 'is_entry' => $isEntry, 'checked_at' => $at, 'latitude' => 25.5, 'longitude' => -103.4, 'within_margin' => true]);
    }

    $rh = companyAccount('Recursos Humanos', role: 'Recursos Humanos');
    $this->actingAs($rh);
    $this->post(route('checadas.link-employee'), ['user_id' => $worker->id, 'employee_id' => $employee->id])->assertRedirect();

    $attendance = Attendance::query()->where(Attendance::EMPLOYEE_ID, $employee->id)->firstOrFail();
    expect($worker->fresh()->employee_id)->toBe($employee->id)
        ->and($attendance->check_in)->toBe('09:05:00')
        ->and($attendance->check_out)->toBe('18:10:00')
        ->and(TimeCheck::query()->where('user_id', $worker->id)->whereNull('attendance_id')->count())->toBe(0)
        ->and(session(SessionKey::FLASH_DATA)['toast']['message'])->toContain('2 checada(s) anteriores');
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('un empleado no puede quedar vinculado a dos cuentas', function () {
    [, $employee] = erpUser('Empleado Unico');
    $first = companyAccount('Primera', role: 'Marketing');
    $second = companyAccount('Segunda', role: 'Marketing');
    $admin = companyAccount('Admin Empresa');
    $this->actingAs($admin);

    $this->post(route('checadas.link-employee'), ['user_id' => $first->id, 'employee_id' => $employee->id])->assertRedirect();
    $this->post(route('checadas.link-employee'), ['user_id' => $second->id, 'employee_id' => $employee->id])->assertSessionHasErrors('employee_id');

    expect($second->fresh()->employee_id)->toBeNull();
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

/** Hace checar a un empleado con horario de 9 a 18 y devuelve sus registros. */
function checarHoras($test, string $name, array $times, array $schedule = ['09:00:00', '18:00:00']): array
{
    [$nexusUser, $employee] = erpUser($name);
    foreach ([1, 2] as $weekday) {
        WorkSchedule::query()->create([
            'employee_id' => $employee->id, 'weekday' => $weekday, 'check_in_time' => $schedule[0], 'check_out_time' => $schedule[1],
            'is_rest_day' => false, 'valid_from' => '2026-11-01',
        ]);
    }
    $test->actingAs(companyAccount($name, $nexusUser->id));
    foreach ($times as $time) {
        $test->travelTo(CarbonImmutable::parse(strlen($time) > 8 ? $time : "2026-11-30 {$time}", 'America/Mexico_City')->utc());
        checar($test);
    }

    return [$employee, Attendance::query()->where('employee_id', $employee->id)->orderBy('attendance_date')->orderBy('check_in')->get()
        ->map(fn (Attendance $a): array => [$a->check_in, $a->check_out, $a->late_minutes, $a->early_leave_minutes, (int) round($a->overtime_hours * 60), $a->worked_seconds, $a->status])->all()];
}

test('cada entrada con su salida es un registro y el día se calcula completo', function (array $times, array $expected) {
    [, $records] = checarHoras($this, 'Varias Jornadas', $times);

    expect($records)->toBe($expected);
})->with([
    'una jornada abierta' => [['09:00:00'], [['09:00:00', null, 0, 0, 0, 0, 'on_time']]],
    'salir a comer no es salida anticipada ni regresar es retardo' => [
        ['09:00:00', '14:00:00', '15:00:00', '18:30:00'],
        [['09:00:00', '14:00:00', 0, 0, 0, 18000, 'on_time'], ['15:00:00', '18:30:00', 0, 0, 30, 12600, 'on_time']],
    ],
    'se fue y no regresó' => [['09:00:00', '14:00:00'], [['09:00:00', '14:00:00', 0, 240, 0, 18000, 'early_leave']]],
    'regresó pero se fue temprano' => [
        ['09:10:00', '14:00:00', '15:00:00', '17:00:00'],
        [['09:10:00', '14:00:00', 10, 0, 0, 17400, 'late'], ['15:00:00', '17:00:00', 0, 60, 0, 7200, 'early_leave']],
    ],
    'regresar después de la salida no repone la jornada' => [
        ['09:00:00', '14:00:00', '19:00:00', '20:00:00'],
        [['09:00:00', '14:00:00', 0, 240, 0, 18000, 'early_leave'], ['19:00:00', '20:00:00', 0, 0, 60, 3600, 'on_time']],
    ],
    'la madrugada no oculta el retardo' => [
        ['01:20:19', '01:21:06', '09:20:00', '18:00:00'],
        [['01:20:19', '01:21:06', 0, 0, 0, 47, 'out_of_shift'], ['09:20:00', '18:00:00', 20, 0, 0, 31200, 'late']],
    ],
    'varias de madrugada y una abierta' => [
        ['01:20:19', '01:21:06', '01:28:07', '01:29:17', '01:36:00'],
        [['01:20:19', '01:21:06', 0, 0, 0, 47, 'out_of_shift'], ['01:28:07', '01:29:17', 0, 0, 0, 70, 'out_of_shift'], ['01:36:00', null, 0, 0, 0, 0, 'on_time']],
    ],
    'la salida después de medianoche cierra su entrada' => [
        ['09:00:00', '2026-12-01 00:30:00', '2026-12-01 09:00:00'],
        [['09:00:00', '00:30:00', 0, 0, 390, 55800, 'on_time'], ['09:00:00', null, 0, 0, 0, 0, 'on_time']],
    ],
])->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('varios registros en un día cuentan como un solo día trabajado', function () {
    [$employee] = checarHoras($this, 'Un Solo Dia', ['09:00:00', '14:00:00', '15:00:00', '18:00:00']);

    $row = collect(app(EmployeeService::class)->listPageData(1)['employees'])->firstWhere('id', $employee->id);
    expect($row['attendance_stats']['attended'])->toBe(1);

    $frequency = DB::table('payroll_frequencies')->where('id', $employee->payroll_frequency_id)->value('code');
    $preview = app(PreNominaService::class)->preview(1, '2026-11-30', '2026-11-30', $frequency);
    expect(collect($preview['rows'])->firstWhere('employee_id', $employee->id)['dias_trabajados'])->toBe(1);

    $this->get(route('pre-nomina.asistencias', ['date' => '2026-11-30', 'employee_id' => $employee->id]))
        ->assertInertia(fn ($page) => $page->has('attendances', 2)->where('attendances.0.checkIn', '15:00:00')->where('attendances.1.checkIn', '09:00:00'));
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('corregir un registro recalcula los demás del día', function () {
    [$employee] = checarHoras($this, 'Corregido', ['09:20:00', '14:00:00', '15:00:00', '17:00:00']);
    $first = Attendance::query()->where('employee_id', $employee->id)->orderBy('check_in')->first();

    $this->put(route('pre-nomina.asistencias.update', $first), ['check_in' => '15:30', 'check_out' => '18:00'])->assertSessionHasNoErrors();

    expect(Attendance::query()->where('employee_id', $employee->id)->orderBy('check_in')->get()->map(fn ($a) => [$a->check_in, $a->late_minutes, $a->early_leave_minutes])->all())
        ->toBe([['15:00:00', 360, 0], ['15:30:00', 0, 0]]);
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('la checada de madrugada de unos segundos queda fuera de horario', function () {
    [$nexusUser, $employee] = erpUser('Madrugada');
    WorkSchedule::query()->create([
        'employee_id' => $employee->id, 'weekday' => 1, 'check_in_time' => '09:00:00', 'check_out_time' => '18:00:00',
        'is_rest_day' => false, 'valid_from' => '2026-11-01',
    ]);
    $this->actingAs(companyAccount('Madrugada', $nexusUser->id));
    foreach (['01:03:24', '01:03:51'] as $time) {
        $this->travelTo(CarbonImmutable::parse("2026-11-30 {$time}", 'America/Mexico_City')->utc());
        checar($this);
    }

    $row = Attendance::query()->where(Attendance::EMPLOYEE_ID, $employee->id)->firstOrFail();
    expect([$row->status, $row->worked_seconds, $row->early_leave_minutes, $row->late_minutes])->toBe(['out_of_shift', 27, 1016, 0]);
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('Asistencias pone primero a quien acaba de checar', function () {
    [$old] = checarHoras($this, 'Checo Antes', ['17:00:00', '17:30:00']);
    [$recent] = checarHoras($this, 'Checo Ahora', ['09:00:00', '10:00:00', '11:00:00']);

    $this->get(route('pre-nomina.asistencias', ['date' => '2026-11-30']))->assertInertia(fn ($page) => $page
        ->where('attendances.0.employee_id', $recent->id)->where('attendances.0.checkIn', '11:00:00')->where('attendances.0.checkOut', null)
        ->where('attendances.1.employee_id', $recent->id)->where('attendances.1.checkIn', '09:00:00')
        ->where('attendances.2.employee_id', $old->id));
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');
