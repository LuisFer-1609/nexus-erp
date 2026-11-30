<?php

use App\Models\Nexus\Attendance;
use App\Models\Nexus\Employee;
use App\Models\User;
use App\Services\PreNominaService;
use Illuminate\Support\Facades\DB;

$requiresMysql = fn (): bool => ! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

/** Empresa con un empleado, horario, asistencia, periodo y nómina, y su cuenta de RH. */
function empresaConNomina(string $name): array
{
    $company = DB::table('companies')->insertGetId(['name' => $name, 'is_active' => 1]);
    $role = DB::table('roles')->where('name', 'Recursos Humanos')->value('id');
    $erp = DB::table('users')->insertGetId(['company_id' => $company, 'role_id' => $role, 'name' => "Empleado {$name}", 'passwd' => 'x', 'is_active' => 1]);
    $area = DB::table('areas')->insertGetId(['company_id' => $company, 'code' => 'A', 'name' => 'Área']);
    $position = DB::table('positions')->insertGetId(['company_id' => $company, 'area_id' => $area, 'code' => 'P', 'name' => 'Puesto']);
    $frequency = DB::table('payroll_frequencies')->value('id');
    $employee = DB::table('employees')->insertGetId([
        'id_user' => $erp, 'nationality_id' => DB::table('nationalities')->value('id'), 'payroll_frequency_id' => $frequency,
        'area_id' => $area, 'position_id' => $position, 'code' => "E-{$name}", 'status' => 'activo',
    ]);
    $schedule = DB::table('work_schedules')->insertGetId([
        'employee_id' => $employee, 'weekday' => 1, 'check_in_time' => '09:00:00', 'check_out_time' => '18:00:00', 'is_rest_day' => 0, 'valid_from' => '2026-11-01',
    ]);
    $attendance = Attendance::query()->create(['employee_id' => $employee, 'attendance_date' => '2026-11-30', 'check_in' => '09:00:00', 'check_out' => '18:00:00', 'status' => 'on_time'])->id;
    $period = DB::table('payroll_periods')->insertGetId(['company_id' => $company, 'payroll_frequency_id' => $frequency, 'start_date' => '2026-11-16', 'end_date' => '2026-11-30', 'status' => 'Borrador']);
    $payroll = DB::table('payrolls')->insertGetId(['payroll_period_id' => $period, 'employee_id' => $employee, 'days_worked' => 7, 'status' => 'Borrador']);
    $account = User::factory()->create();
    $account->forceFill(['company_id' => $company, 'role_id' => $role])->save();

    return compact('employee', 'schedule', 'attendance', 'period', 'payroll', 'account');
}

test('asistencias y periodos muestran solo lo de la empresa', function () {
    $a = empresaConNomina('Alfa');
    $b = empresaConNomina('Beta');

    foreach ([[$a, $b], [$b, $a]] as [$own, $other]) {
        $this->actingAs($own['account']);
        $this->get(route('pre-nomina.asistencias', ['date' => '2026-11-30']))->assertOk()->assertInertia(fn ($page) => $page
            ->has('employees', 1)->where('employees.0.id', $own['employee'])
            ->has('attendances', 1)->where('attendances.0.id', $own['attendance']));
        $this->get(route('pre-nomina.asistencias', ['date' => '2026-11-30', 'employee_id' => $other['employee']]))
            ->assertInertia(fn ($page) => $page->has('attendances', 0));
        $this->get(route('pre-nomina.asistencias.show', $own['attendance']))->assertOk();
        expect(collect(app(PreNominaService::class)->getPayrollData($own['account']->company_id)['periods'])->pluck('id')->all())
            ->not->toContain((string) $other['period']);
    }
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('no se puede ver ni modificar nada de otra empresa', function () {
    $mine = empresaConNomina('Alfa');
    $other = empresaConNomina('Beta');
    $this->actingAs($mine['account']);

    $this->get(route('pre-nomina.asistencias.show', $other['attendance']))->assertNotFound();
    $this->put(route('pre-nomina.asistencias.update', $other['attendance']), ['check_in' => '10:00', 'check_out' => '11:00'])->assertNotFound();
    $this->put(route('pre-nomina.horarios.update', [$other['employee'], $other['schedule']]), ['day_of_week' => 1, 'start_time' => '01:00', 'end_time' => '02:00', 'is_day_off' => false])->assertNotFound();
    $this->put(route('pre-nomina.empleados.update', $other['employee']), [])->assertStatus(404);
    $this->delete(route('pre-nomina.empleados.destroy', $other['employee']))->assertNotFound();
    $this->post(route('pre-nomina.ajustar'), ['payrollId' => $other['payroll'], 'days' => 1])->assertNotFound();
    $this->post(route('pre-nomina.recalcular'), ['periodId' => $other['period']])->assertNotFound();
    $this->post(route('pre-nomina.cambiar-estado'), ['periodId' => $other['period'], 'status' => 'Cerrado'])->assertNotFound();

    expect(Attendance::query()->find($other['attendance'])->check_in)->toBe('09:00:00')
        ->and(DB::table('work_schedules')->where('id', $other['schedule'])->value('check_in_time'))->toBe('09:00:00')
        ->and(DB::table('payrolls')->where('id', $other['payroll'])->value('days_worked'))->toBe(7)
        ->and(DB::table('payroll_periods')->where('id', $other['period'])->value('status'))->toBe('Borrador')
        ->and(Employee::query()->whereKey($other['employee'])->exists())->toBeTrue();
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('lo propio sí se puede modificar', function () {
    $mine = empresaConNomina('Alfa');
    $this->actingAs($mine['account']);

    $this->put(route('pre-nomina.asistencias.update', $mine['attendance']), ['check_in' => '09:30', 'check_out' => '19:00'])->assertRedirect()->assertSessionHasNoErrors();
    $this->put(route('pre-nomina.horarios.update', [$mine['employee'], $mine['schedule']]), ['day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '17:00', 'is_day_off' => false])->assertRedirect();
    $this->post(route('pre-nomina.cambiar-estado'), ['periodId' => $mine['period'], 'status' => 'Cerrado'])->assertRedirect();

    $row = Attendance::query()->find($mine['attendance']);
    expect([$row->late_minutes, (float) $row->overtime_hours, $row->worked_seconds, $row->status])->toBe([30, 1.0, 34200, 'late'])
        ->and(DB::table('payroll_periods')->where('id', $mine['period'])->value('status'))->toBe('Cerrado');
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');
