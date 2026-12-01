<?php

use App\Models\Nexus\Employee;
use App\Models\TimeCheck;
use App\Services\AttendanceCalculator;
use App\Services\AttendanceDay;
use App\Services\PreNominaService;
use App\Services\TimeCheckAttendanceSync;
use App\Services\UserProvisioningService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

it('genera correos corporativos automáticos con formato primernombre.puesto@empresa.com', function (
    string $firstName,
    string $position,
    string $company,
    string $expected,
) {
    $service = new UserProvisioningService;

    expect($service->buildBaseEmail($firstName, $position, $company))->toBe($expected);
})->with([
    'nombre simple y puesto simple' => ['Eduardo', 'Gerente', 'Nexus', 'eduardo.gerente@nexus.com'],
    'nombre compuesto con acentos y empresa con espacios' => ['María José', 'Auxiliar RH', 'Acme México', 'maria.auxiliar-rh@acmemexico.com'],
    'empresa que ya incluye .com' => ['Carlos Alberto', 'Vendedor Senior', 'Desarrollos.com', 'carlos.vendedor-senior@desarrollos.com'],
    'campos vacíos usan valores seguros' => ['', '', '', 'usuario.colaborador@empresa.com'],
]);

it('genera contraseñas seguras con mayúsculas, minúsculas, números y símbolos', function () {
    $service = new UserProvisioningService;
    $passwordA = $service->generateSecurePassword(14);
    $passwordB = $service->generateSecurePassword(14);

    expect(strlen($passwordA))->toBe(14)
        ->and($passwordA)->not->toBe($passwordB)
        ->and(preg_match('/[A-Z]/', $passwordA))->toBe(1)
        ->and(preg_match('/[a-z]/', $passwordA))->toBe(1)
        ->and(preg_match('/[0-9]/', $passwordA))->toBe(1)
        ->and(preg_match('/[!@#$%&*?]/', $passwordA))->toBe(1);
});

it('arma el paquete y contenido .txt con RFC de empresa, correo, contraseña y sueldo', function () {
    $service = new UserProvisioningService;

    $payload = $service->buildCredentialsPayload(
        companyName: 'Nexus Tech SA',
        companyRfc: 'ntc010101ab1',
        employeeName: 'Ana López',
        employeeCode: 'EMP-042',
        positionName: 'Analista Contable',
        roleName: 'Recursos Humanos',
        email: 'ana.analista-contable@nexustechsa.com',
        plainPassword: 'Ab3!Xy9@Mn4#Pq',
        dailySalary: 850.0,
    );

    expect($payload['company_rfc'])->toBe('NTC010101AB1')
        ->and($payload['filename'])->toBe('credenciales-ana-lopez-analista-contable.txt')
        ->and($payload['txt_content'])
        ->toContain('Nexus Tech SA')
        ->toContain('NTC010101AB1')
        ->toContain('ana.analista-contable@nexustechsa.com')
        ->toContain('Ab3!Xy9@Mn4#Pq')
        ->toContain('$850.00 MXN');
});

it('calcula el salario diario efectivo y tarifa de hora extra desde el empleado', function () {
    $custom = new Employee([
        Employee::DAILY_SALARY => 800.0,
        Employee::OVERTIME_RATE => null,
    ]);
    $withExplicitOvertime = new Employee([
        Employee::DAILY_SALARY => 800.0,
        Employee::OVERTIME_RATE => 250.0,
    ]);
    $empty = new Employee;

    expect($custom->effectiveDailySalary())->toBe(800.0)
        ->and($custom->effectiveOvertimeRate())->toBe(200.0)
        ->and($withExplicitOvertime->effectiveOvertimeRate())->toBe(250.0)
        ->and($empty->effectiveDailySalary())->toBe(500.0)
        ->and($empty->effectiveOvertimeRate())->toBe(125.0);
});

it('alterna correctamente Entrada y Salida y reinicia entradas abiertas antiguas (>18h)', function () {
    $sync = new TimeCheckAttendanceSync(
        new AttendanceDay(new AttendanceCalculator),
        new PreNominaService,
    );
    $now = CarbonImmutable::parse('2026-12-01 09:00:00', 'UTC');

    $makeCheck = static function (bool $isEntry, CarbonImmutable $at): TimeCheck {
        $check = new TimeCheck;
        $check->setRawAttributes([
            'is_entry' => $isEntry,
            'checked_at' => $at->format('Y-m-d H:i:s'),
        ]);

        return $check;
    };

    $recentEntry = $makeCheck(true, $now->subHours(5));
    $overnightEntry = $makeCheck(true, $now->subMinutes(930)); // 15.5h
    $staleEntry = $makeCheck(true, $now->subHours(20));
    $recentExit = $makeCheck(false, $now->subHours(1));

    expect($sync->nextIsEntry(null, $now))->toBeTrue()
        ->and($sync->nextIsEntry($recentEntry, $now))->toBeFalse()
        ->and($sync->nextIsEntry($overnightEntry, $now))->toBeFalse()
        ->and($sync->nextIsEntry($staleEntry, $now))->toBeTrue()
        ->and($sync->nextIsEntry($recentExit, $now))->toBeTrue();
});
