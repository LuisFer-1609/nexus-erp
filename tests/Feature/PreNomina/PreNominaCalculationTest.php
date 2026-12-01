<?php

use App\Models\Nexus\Area;
use App\Models\Nexus\Attendance;
use App\Models\Nexus\Employee;
use App\Models\Nexus\Incident;
use App\Models\Nexus\Nationality;
use App\Models\Nexus\Payroll;
use App\Models\Nexus\PayrollDetail;
use App\Models\Nexus\PayrollFrequency;
use App\Models\Nexus\PayrollPeriod;
use App\Models\Nexus\Position;
use App\Models\Nexus\User as NexusUser;
use App\Models\Nexus\WorkSchedule;
use App\Models\TimeCheck;
use App\Models\User;
use App\Services\PreNominaService;
use App\Services\TimeCheckAttendanceSync;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

$requiresMysql = fn (): bool => ! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

/** Crea un empleado en la empresa 1 con la frecuencia indicada y horario L-S 09:00-18:00. */
function empleadoConFrecuencia(string $name, int $frequencyId): array
{
    $nexusUser = NexusUser::query()->create([
        NexusUser::COMPANY_ID => 1,
        NexusUser::ROLE_ID => 4,
        NexusUser::NICKNAME => Str::slug($name, '.').'.'.Str::lower(Str::random(4)),
        NexusUser::NAME => $name,
        NexusUser::LAST_NAME => 'Prueba',
        NexusUser::PASSWD => Hash::make('secret'),
        NexusUser::IS_ACTIVE => true,
        NexusUser::IS_ADMIN => false,
    ]);

    $employee = Employee::query()->create([
        Employee::ID_USER => $nexusUser->id,
        Employee::NATIONALITY_ID => Nationality::query()->firstOrFail()->id,
        Employee::PAYROLL_FREQUENCY_ID => $frequencyId,
        Employee::AREA_ID => Area::query()->where(Area::COMPANY_ID, 1)->firstOrFail()->id,
        Employee::POSITION_ID => Position::query()->where(Position::COMPANY_ID, 1)->firstOrFail()->id,
        Employee::CODE => 'PN-'.Str::upper(Str::random(5)),
        Employee::STATUS => 'activo',
    ]);

    for ($wd = 1; $wd <= 7; $wd++) {
        WorkSchedule::query()->create([
            'employee_id' => $employee->id,
            'weekday' => $wd,
            'check_in_time' => $wd === 7 ? null : '09:00:00',
            'check_out_time' => $wd === 7 ? null : '18:00:00',
            'is_rest_day' => $wd === 7,
            'valid_from' => '2026-01-01',
        ]);
    }

    return [$nexusUser, $employee];
}

function rhAccount(int $companyId = 1, ?int $erpUserId = null, ?int $employeeId = null): User
{
    $user = User::factory()->create();
    $user->forceFill([
        'company_id' => $companyId,
        'role_id' => DB::table('roles')->where('name', 'Recursos Humanos')->value('id'),
        'erp_user_id' => $erpUserId,
        'employee_id' => $employeeId,
    ])->save();

    return $user->fresh();
}

test('crea períodos separados por periodicidad incluyendo frecuencias personalizadas de 12 días', function () {
    $semId = (int) PayrollFrequency::query()->where(PayrollFrequency::CODE, 'semanal')->value(PayrollFrequency::ID);
    $quinId = (int) PayrollFrequency::query()->where(PayrollFrequency::CODE, 'quincenal')->value(PayrollFrequency::ID);
    $mensId = (int) PayrollFrequency::query()->where(PayrollFrequency::CODE, 'mensual')->value(PayrollFrequency::ID);
    $docenal = PayrollFrequency::query()->create([
        PayrollFrequency::CODE => 'docenal_ci',
        PayrollFrequency::NAME => 'Docenal',
        PayrollFrequency::DAYS => 12,
    ]);

    [, $empSem] = empleadoConFrecuencia('Ana Semanal', $semId);
    [, $empQuin] = empleadoConFrecuencia('Luis Quincenal', $quinId);
    [, $empMens] = empleadoConFrecuencia('Sofía Mensual', $mensId);
    [, $emp12] = empleadoConFrecuencia('Carlos Docenal', $docenal->id);

    $service = app(PreNominaService::class);

    $pSem = $service->createPeriodDetailed(1, ['frequencyId' => $semId, 'frequency' => 'Semanal', 'startDate' => '2026-11-30', 'endDate' => '2026-12-06']);
    $pQuin = $service->createPeriodDetailed(1, ['frequencyId' => $quinId, 'frequency' => 'Quincenal', 'startDate' => '2026-11-16', 'endDate' => '2026-11-30']);
    $pMens = $service->createPeriodDetailed(1, ['frequencyId' => $mensId, 'frequency' => 'Mensual', 'startDate' => '2026-11-01', 'endDate' => '2026-11-30']);
    $p12 = $service->createPeriodDetailed(1, ['frequencyId' => $docenal->id, 'frequency' => 'Docenal', 'startDate' => '2026-12-01', 'endDate' => '2026-12-12']);

    $rowSem = collect($service->getPayrollData(1, (string) $pSem['periodId'], (string) $semId)['currentPeriod']['rows']);
    $rowQuin = collect($service->getPayrollData(1, (string) $pQuin['periodId'], (string) $quinId)['currentPeriod']['rows']);
    $rowMens = collect($service->getPayrollData(1, (string) $pMens['periodId'], (string) $mensId)['currentPeriod']['rows']);
    $row12 = collect($service->getPayrollData(1, (string) $p12['periodId'], (string) $docenal->id)['currentPeriod']['rows']);

    expect($rowSem->firstWhere('employeeId', $empSem->id)['days'])->toBe(7)
        ->and($rowSem->pluck('employeeId')->all())->not->toContain($empQuin->id, $empMens->id, $emp12->id)
        ->and($rowQuin->firstWhere('employeeId', $empQuin->id)['days'])->toBe(15)
        ->and($rowMens->firstWhere('employeeId', $empMens->id)['days'])->toBe(30)
        ->and($row12->firstWhere('employeeId', $emp12->id)['days'])->toBe(12)
        ->and($row12->firstWhere('employeeId', $emp12->id)['periodDays'])->toBe(12);
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('múltiples entradas y salidas del checador en el mismo día cuentan como 1 día trabajado y actualizan la pre-nómina abierta', function () {
    $semId = (int) PayrollFrequency::query()->where(PayrollFrequency::CODE, 'semanal')->value(PayrollFrequency::ID);
    [$nexusUser, $employee] = empleadoConFrecuencia('Pedro Checador', $semId);
    $account = rhAccount(1, $nexusUser->id, $employee->id);

    $service = app(PreNominaService::class);
    $period = $service->createPeriodDetailed(1, [
        'frequencyId' => $semId,
        'frequency' => 'Semanal',
        'startDate' => '2026-11-30',
        'endDate' => '2026-12-06',
    ]);

    $sync = app(TimeCheckAttendanceSync::class);
    foreach ([
        ['2026-11-30 09:15:00', true],
        ['2026-11-30 14:00:00', false],
        ['2026-11-30 15:00:00', true],
        ['2026-11-30 19:00:00', false],
    ] as [$localTime, $isEntry]) {
        $check = TimeCheck::query()->create([
            'company_id' => 1,
            'user_id' => $account->id,
            'is_entry' => $isEntry,
            'checked_at' => CarbonImmutable::parse($localTime, 'America/Mexico_City')->utc(),
            'latitude' => 25.5428,
            'longitude' => -103.4067,
            'accuracy_meters' => 10,
            'within_margin' => true,
        ]);
        $sync->sync($check, $account);
    }

    $data = $service->getPayrollData(1, (string) $period['periodId'], (string) $semId);
    $row = collect($data['currentPeriod']['rows'])->firstWhere('employeeId', $employee->id);

    expect($row['days'])->toBe(1)
        ->and($row['workedHours'])->toBe(8.75)
        ->and($row['delays'])->toBe(1)
        ->and($row['lateMinutes'])->toBe(15)
        ->and($row['extra'])->toBe(1.0)
        ->and($row['hasAttendances'])->toBeTrue()
        ->and($row['status'])->toBe('Revisar');
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('ignora registros fuera de horario, respeta faltas justificadas y protege períodos cerrados', function () {
    $docenal = PayrollFrequency::query()->create([
        PayrollFrequency::CODE => 'docenal_lock',
        PayrollFrequency::NAME => 'Docenal Lock',
        PayrollFrequency::DAYS => 12,
    ]);
    [, $employee] = empleadoConFrecuencia('Elena Control', $docenal->id);
    $incidentTypeId = (int) DB::table('incident_types')->value('id');

    // Día 1: out_of_shift (no cuenta), Día 2: falta justificada (no descuenta), Día 3: salida anticipada 120 min
    Attendance::query()->create([
        'employee_id' => $employee->id,
        'attendance_date' => '2026-12-01',
        'check_in' => '01:10:00',
        'check_out' => '01:11:00',
        'worked_seconds' => 60,
        'status' => Attendance::STATUS_OUT_OF_SHIFT,
    ]);
    Attendance::query()->create([
        'employee_id' => $employee->id,
        'attendance_date' => '2026-12-02',
        'status' => Attendance::STATUS_ABSENT,
    ]);
    $incident = new Incident;
    $incident->forceFill([
        Incident::EMPLOYEE_ID => $employee->id,
        Incident::INCIDENT_TYPE_ID => $incidentTypeId,
        Incident::START_DATE => '2026-12-02',
        Incident::END_DATE => '2026-12-02',
        Incident::STATUS => 'justificada',
    ]);
    $incident->save();
    Attendance::query()->create([
        'employee_id' => $employee->id,
        'attendance_date' => '2026-12-03',
        'check_in' => '09:00:00',
        'check_out' => '16:00:00',
        'early_leave_minutes' => 120,
        'worked_seconds' => 25200,
        'status' => Attendance::STATUS_EARLY_LEAVE,
    ]);

    $service = app(PreNominaService::class);
    $period = $service->createPeriodDetailed(1, [
        'frequencyId' => $docenal->id,
        'frequency' => 'Docenal Lock',
        'startDate' => '2026-12-01',
        'endDate' => '2026-12-12',
    ]);

    $row = collect($service->getPayrollData(1, (string) $period['periodId'], (string) $docenal->id)['currentPeriod']['rows'])
        ->firstWhere('employeeId', $employee->id);

    expect($row['days'])->toBe(1)
        ->and($row['absences'])->toBe(0)
        ->and($row['justifiedAbsences'])->toBe(1)
        ->and($row['earlyLeaveMinutes'])->toBe(120)
        ->and($row['concepts']['earlyLeavePenalty'])->toBe(125.0);

    // Ajuste manual persiste motivo en payroll_details y vuelve en getPayrollData
    $saved = $service->saveAdjustment(1, $row['id'], [
        'days' => 1,
        'perceptions' => 1000,
        'deductions' => 200,
        'net' => 800,
        'bonus' => 500,
        'adjustmentReason' => 'Bono validado por RH',
        'status' => 'Correcto',
    ]);
    expect($saved)->toBeTrue()
        ->and(PayrollDetail::query()->where(PayrollDetail::PAYROLL_ID, $row['id'])->count())->toBe(1);

    $afterAdjust = collect($service->getPayrollData(1, (string) $period['periodId'], (string) $docenal->id)['currentPeriod']['rows'])
        ->firstWhere('employeeId', $employee->id);
    expect($afterAdjust['concepts']['adjustmentReason'])->toBe('Bono validado por RH');

    // Al cerrar el período, bloquea cualquier edición, bono, aprobación o eliminación
    $service->updatePeriodStatus($period['periodId'], 'Cerrado');
    expect($service->saveAdjustment(1, $row['id'], ['days' => 5]))->toBeFalse()
        ->and($service->bulkApprove(1, [$row['id']]))->toBe(0)
        ->and($service->bulkBonus(1, [$row['id']], 500))->toBe(0)
        ->and($service->deleteDraftPeriod(1, $period['periodId'])['deleted'])->toBeFalse();

    // En Borrador sí permite eliminar limpiamente
    $service->updatePeriodStatus($period['periodId'], 'Borrador');
    expect($service->deleteDraftPeriod(1, $period['periodId'])['deleted'])->toBeTrue()
        ->and(PayrollPeriod::query()->find($period['periodId']))->toBeNull()
        ->and(Payroll::query()->where(Payroll::PAYROLL_PERIOD_ID, $period['periodId'])->count())->toBe(0);
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('usa el salario diario guardado en cada empleado al calcular la pre-nómina', function () {
    $semId = (int) PayrollFrequency::query()->where(PayrollFrequency::CODE, 'semanal')->value(PayrollFrequency::ID);
    [, $employee] = empleadoConFrecuencia('Mateo Sueldo', $semId);
    $employee->update([
        Employee::DAILY_SALARY => 900.0,
        Employee::OVERTIME_RATE => 225.0,
    ]);

    Attendance::query()->create([
        'employee_id' => $employee->id,
        'attendance_date' => '2026-12-07',
        'check_in' => '09:00:00',
        'check_out' => '20:00:00',
        'overtime_hours' => 2.0,
        'worked_seconds' => 39600,
        'status' => Attendance::STATUS_ON_TIME,
    ]);

    $service = app(PreNominaService::class);
    $period = $service->createPeriodDetailed(1, [
        'frequencyId' => $semId,
        'frequency' => 'Semanal',
        'startDate' => '2026-12-07',
        'endDate' => '2026-12-13',
    ]);

    $row = collect($service->getPayrollData(1, (string) $period['periodId'], (string) $semId)['currentPeriod']['rows'])
        ->firstWhere('employeeId', $employee->id);

    expect($row['dailyRate'])->toBe(900.0)
        ->and($row['hourlyOvertimeRate'])->toBe(225.0)
        ->and($row['concepts']['salary'])->toBe(900.0)
        ->and($row['concepts']['overtime'])->toBe(450.0)
        ->and($row['perceptions'])->toBe(1350.0);
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');
