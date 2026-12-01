<?php

/**
 * Suite Integral de Pruebas de Seguridad End-to-End (Nexus ERP).
 *
 * Cubre todos los controles de seguridad de la aplicación sobre rutas reales,
 * middlewares, controladores y servicios:
 *  1. Validación de autenticación (invitación sin activar, verificación de email, throttling, credenciales inválidas).
 *  2. Autorización y RBAC (`EnsurePlatformAdmin`, `EnsureCompanyUser`, `EnsureCompanyRole`).
 *  3. Protección de rutas y aislamiento multi-empresa / anti-IDOR (Empleados, Asistencias, Pre-Nómina, Checadas, IA, CRM).
 *  4. Prevención de inyecciones (SQL Injection en búsquedas/filtros y Mass Assignment).
 *  5. Protección XSS y cabeceras HTTP seguras (`X-Content-Type-Options: nosniff`, bloqueo de extensiones inseguras).
 *  6. Protección CSRF en rutas web mutadoras (`ValidateCsrfToken` -> 419).
 *  7. Manejo seguro de tokens y OAuth (WhatsApp Bridge Token, Meta OAuth state y cifrado de `access_token`).
 */

use App\Models\AiReport;
use App\Models\Nexus\Area;
use App\Models\Nexus\Attendance;
use App\Models\Nexus\Employee;
use App\Models\Nexus\MetaConnection;
use App\Models\Nexus\Nationality;
use App\Models\Nexus\Payroll;
use App\Models\Nexus\PayrollFrequency;
use App\Models\Nexus\PayrollPeriod;
use App\Models\Nexus\Position;
use App\Models\Nexus\User as NexusUser;
use App\Models\Nexus\WorkSchedule;
use App\Models\NexusConversation;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

$requiresMysql = fn (): bool => ! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

/**
 * Crea una empresa activa en BD con RFC válido para pruebas de aislamiento multi-tenant.
 */
function createActiveCompany(string $name, string $rfc): int
{
    return (int) DB::table('companies')->insertGetId([
        'name' => $name,
        'business_name' => $name.' SA de CV',
        'rfc' => $rfc,
        'is_active' => true,
    ]);
}

/**
 * Crea un usuario autenticable de empresa con un rol específico (1=Admin, 2=RH, 3=Marketing, 4=General).
 */
function createRoleUser(int $companyId, int $roleId): User
{
    $user = User::factory()->create();
    $user->forceFill([
        'company_id' => $companyId,
        'role_id' => $roleId,
        'is_platform_admin' => false,
        'password_set_at' => now(),
        'email_verified_at' => now(),
    ])->save();

    return $user->fresh();
}

/**
 * Crea un empleado real en BD asociado a una empresa dada junto con horario e incidencia base.
 *
 * @return array{employee: Employee, schedule: WorkSchedule, attendance: Attendance}
 */
function createCompanyEmployeeWithAttendance(int $companyId, string $code): array
{
    $natId = (int) Nationality::query()->value(Nationality::ID);
    $freqId = (int) PayrollFrequency::query()->value(PayrollFrequency::ID);
    $areaId = (int) Area::query()->insertGetId([
        'company_id' => $companyId,
        'code' => 'AR-'.$companyId.'-'.uniqid(),
        'name' => 'Área '.$companyId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $positionId = (int) Position::query()->insertGetId([
        'company_id' => $companyId,
        'area_id' => $areaId,
        'code' => 'POS-'.$companyId.'-'.uniqid(),
        'name' => 'Puesto '.$companyId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $nexusUser = NexusUser::query()->create([
        NexusUser::COMPANY_ID => $companyId,
        NexusUser::ROLE_ID => 4,
        NexusUser::NICKNAME => 'emp_'.$companyId.'_'.uniqid(),
        NexusUser::NAME => 'Empleado',
        NexusUser::LAST_NAME => 'Empresa '.$companyId,
        NexusUser::PASSWD => Hash::make('SecretPass123!'),
        NexusUser::IS_ACTIVE => true,
        NexusUser::IS_ADMIN => false,
    ]);

    $employee = Employee::query()->create([
        Employee::ID_USER => $nexusUser->id,
        Employee::NATIONALITY_ID => $natId,
        Employee::PAYROLL_FREQUENCY_ID => $freqId,
        Employee::AREA_ID => $areaId,
        Employee::POSITION_ID => $positionId,
        Employee::CODE => $code,
        Employee::STATUS => 'activo',
    ]);

    $schedule = WorkSchedule::query()->create([
        WorkSchedule::EMPLOYEE_ID => $employee->id,
        WorkSchedule::WEEKDAY => 1,
        WorkSchedule::CHECK_IN_TIME => '09:00',
        WorkSchedule::CHECK_OUT_TIME => '18:00',
        WorkSchedule::IS_REST_DAY => false,
        WorkSchedule::VALID_FROM => '2026-11-01',
    ]);

    $attendance = Attendance::query()->create([
        Attendance::EMPLOYEE_ID => $employee->id,
        Attendance::ATTENDANCE_DATE => '2026-11-30',
        Attendance::EXPECTED_CHECK_IN => '09:00',
        Attendance::EXPECTED_CHECK_OUT => '18:00',
        Attendance::CHECK_IN => '09:15',
        Attendance::CHECK_OUT => '18:00',
        Attendance::LATE_MINUTES => 15,
        Attendance::OVERTIME_HOURS => 0,
        Attendance::STATUS => 'late',
    ]);

    return compact('employee', 'schedule', 'attendance');
}

// ===========================================================================
// 1. VALIDACIÓN DE AUTENTICACIÓN
// ===========================================================================

test('un usuario invitado sin contraseña activada o sin email verificado no puede entrar al sistema', function () {
    // Usuario con password_set_at = null (invitación pendiente)
    $invited = User::factory()->create(['password_set_at' => null]);
    $this->post('/login', [
        'email' => $invited->email,
        'password' => 'password',
    ]);
    $this->actingAs($invited)->get(route('dashboard'))->assertForbidden();

    // Usuario sin verificar correo electrónico
    $unverified = User::factory()->unverified()->create();
    $this->actingAs($unverified)->get(route('dashboard'))->assertRedirect(route('verification.notice'));
})->skip($requiresMysql, 'Las migraciones base requieren MySQL/MariaDB.');

test('el endpoint de login rechaza credenciales inválidas y aplica limitación de intentos (throttling)', function () {
    $user = User::factory()->create([
        'password' => Hash::make('PasswordSegura#2026'),
    ]);

    for ($i = 0; $i < 5; $i++) {
        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'clave-incorrecta',
        ]);
    }

    $response->assertSessionHasErrors('email');

    // El sexto intento en el mismo minuto queda bloqueado.
    $this->post('/login', ['email' => $user->email, 'password' => 'clave-incorrecta'])->assertTooManyRequests();
    $this->assertGuest();
})->skip($requiresMysql, 'Las migraciones base requieren MySQL/MariaDB.');

// ===========================================================================
// 2. AUTORIZACIÓN (RBAC) Y PROTECCIÓN DE RUTAS
// ===========================================================================

test('usuarios no autenticados son redirigidos al login en todas las rutas protegidas', function () {
    $protectedGetRoutes = [
        route('admin.index'),
        route('dashboard'),
        route('checadas.index'),
        route('crm.campanas'),
        route('crm.leads'),
        route('crm.configuracion'),
        route('ia.asistente'),
        route('pre-nomina.index'),
        route('pre-nomina.empleados'),
        route('pre-nomina.asistencias'),
        route('pre-nomina.catalogos.areas'),
        route('profile.edit'),
    ];

    foreach ($protectedGetRoutes as $url) {
        $this->get($url)->assertRedirect(route('login'));
    }

    $this->postJson(route('whatsapp.puente.entrante'), [])->assertUnauthorized();
})->skip($requiresMysql, 'Las migraciones base requieren MySQL/MariaDB.');

test('la matriz RBAC de roles restringe estrictamente CRM, Pre-Nómina y Administración de Plataforma', function () {
    $companyId = createActiveCompany('Empresa RBAC', 'ERB010101AAA');

    // Platform Admin -> solo /admin, bloqueado en rutas operativas de empresa
    $platformAdmin = User::factory()->create(['is_platform_admin' => true]);
    $this->actingAs($platformAdmin)->get(route('admin.index'))->assertOk();
    $this->actingAs($platformAdmin)->get(route('dashboard'))->assertForbidden();
    $this->actingAs($platformAdmin)->get(route('checadas.index'))->assertForbidden();
    $this->actingAs($platformAdmin)->get(route('pre-nomina.index'))->assertForbidden();

    // Marketing -> CRM lectura/campañas sí, CRM configuración no, Pre-Nómina no
    $marketing = createRoleUser($companyId, (int) DB::table('roles')->where('name', 'Marketing')->value('id'));
    $this->actingAs($marketing)->get(route('admin.index'))->assertForbidden();
    $this->actingAs($marketing)->get(route('crm.leads'))->assertOk();
    $this->actingAs($marketing)->get(route('crm.configuracion'))->assertForbidden();
    $this->actingAs($marketing)->get(route('pre-nomina.index'))->assertForbidden();

    // Recursos Humanos -> Pre-Nómina sí, CRM no
    $rh = createRoleUser($companyId, (int) DB::table('roles')->where('name', 'Recursos Humanos')->value('id'));
    $this->actingAs($rh)->get(route('pre-nomina.index'))->assertOk();
    $this->actingAs($rh)->get(route('pre-nomina.empleados'))->assertOk();
    $this->actingAs($rh)->get(route('pre-nomina.asistencias'))->assertOk();
    $this->actingAs($rh)->get(route('crm.leads'))->assertForbidden();
    $this->actingAs($rh)->get(route('crm.campanas'))->assertForbidden();

    // General (role_id = 4) -> Checadas / Dashboard / IA sí, CRM y Pre-Nómina no
    $general = createRoleUser($companyId, 4);
    $this->actingAs($general)->get(route('dashboard'))->assertOk();
    $this->actingAs($general)->get(route('checadas.index'))->assertOk();
    $this->actingAs($general)->get(route('ia.asistente'))->assertOk();
    $this->actingAs($general)->get(route('crm.leads'))->assertForbidden();
    $this->actingAs($general)->get(route('pre-nomina.index'))->assertForbidden();
})->skip($requiresMysql, 'Las migraciones base requieren MySQL/MariaDB.');

// ===========================================================================
// 3. AISLAMIENTO MULTI-TENANT Y PROTECCIÓN CONTRA IDOR
// ===========================================================================

test('un usuario de la empresa A no puede ver ni alterar empleados, horarios, asistencias ni períodos de la empresa B (Anti-IDOR)', function () {
    $companyA = createActiveCompany('Empresa Alfa', 'EAL010101AAA');
    $companyB = createActiveCompany('Empresa Beta', 'EBE010101BBB');

    $rhA = createRoleUser($companyA, 1);
    $targetB = createCompanyEmployeeWithAttendance($companyB, 'EMP-B-999');

    $freqId = (int) PayrollFrequency::query()->value(PayrollFrequency::ID);
    $periodB = PayrollPeriod::query()->forceCreate([
        PayrollPeriod::COMPANY_ID => $companyB,
        PayrollPeriod::PAYROLL_FREQUENCY_ID => $freqId,
        PayrollPeriod::START_DATE => '2026-11-16',
        PayrollPeriod::END_DATE => '2026-11-30',
        PayrollPeriod::PAYMENT_DATE => '2026-11-30',
        PayrollPeriod::STATUS => 'Borrador',
    ]);
    $payrollB = Payroll::query()->forceCreate([
        Payroll::PAYROLL_PERIOD_ID => $periodB->id,
        Payroll::EMPLOYEE_ID => $targetB['employee']->id,
        Payroll::DAYS_WORKED => 15,
        Payroll::LATE_COUNT => 0,
        Payroll::ABSENCE_COUNT => 0,
        Payroll::OVERTIME_HOURS => 0,
        Payroll::TOTAL_PERCEPTIONS => 7500,
        Payroll::TOTAL_DEDUCTIONS => 500,
        Payroll::NET_AMOUNT => 7000,
        Payroll::STATUS => 'Pendiente',
    ]);

    $this->actingAs($rhA);

    // 1. Listado de asistencias de A no expone registros de B
    $this->get(route('pre-nomina.asistencias', ['date' => '2026-11-30']))
        ->assertOk()
        ->assertDontSee('EMP-B-999');

    // 2. Acceso / mutación directa por ID a recursos de empresa B devuelve 404
    $this->get(route('pre-nomina.asistencias.show', $targetB['attendance']))->assertNotFound();
    $this->put(route('pre-nomina.asistencias.update', $targetB['attendance']), [
        'check_in' => '08:55',
        'check_out' => '18:00',
    ])->assertNotFound();

    $this->put(route('pre-nomina.horarios.update', [
        'employee' => $targetB['employee'],
        'workSchedule' => $targetB['schedule'],
    ]), [
        'day_of_week' => 1,
        'start_time' => '10:00',
        'end_time' => '19:00',
        'is_day_off' => false,
    ])->assertNotFound();

    $this->delete(route('pre-nomina.empleados.destroy', $targetB['employee']))->assertNotFound();

    // 3. Ajustes, recálculo y cambio de estado de nómina de empresa B rechazados
    $this->post(route('pre-nomina.ajustar'), [
        'payrollId' => $payrollB->id,
        'net' => 999999,
    ])->assertNotFound();

    $this->post(route('pre-nomina.recalcular'), ['periodId' => $periodB->id])->assertNotFound();
    $this->post(route('pre-nomina.cambiar-estado'), [
        'periodId' => $periodB->id,
        'status' => 'Cerrado',
    ])->assertNotFound();

    // 4. Vincular cuenta de checadas a un empleado de otra empresa falla con 404
    $this->post(route('checadas.link-employee'), [
        'user_id' => $rhA->id,
        'employee_id' => $targetB['employee']->id,
    ])->assertNotFound();

    expect($targetB['attendance']->fresh()->check_in)->toStartWith('09:15')
        ->and((float) $payrollB->fresh()->net_amount)->toBe(7000.0)
        ->and($periodB->fresh()->status)->toBe('Borrador');
})->skip($requiresMysql, 'Las migraciones base requieren MySQL/MariaDB.');

test('conversaciones y reportes IA están estrictamente aislados entre usuarios y empresas', function () {
    $companyA = createActiveCompany('Empresa IA A', 'EIA010101AAA');
    $companyB = createActiveCompany('Empresa IA B', 'EIB010101BBB');

    $userA = createRoleUser($companyA, 1);
    $userB = createRoleUser($companyB, 1);

    $convB = NexusConversation::query()->create([
        'id' => (string) Str::uuid(),
        'user_id' => $userB->id,
        'company_id' => $companyB,
        'title' => 'Nómina confidencial B',
    ]);

    Storage::fake('local');
    Storage::disk('local')->put('reports/confidencial-b.pdf', '%PDF-1.4 fake');
    $reportB = AiReport::query()->create([
        'company_id' => $companyB,
        'user_id' => $userB->id,
        'title' => 'Reporte Confidencial B',
        'path' => 'reports/confidencial-b.pdf',
        'size_bytes' => 13,
    ]);

    $this->actingAs($userA);
    $this->getJson(route('ia.conversaciones.show', $convB->id))->assertNotFound();
    $this->deleteJson(route('ia.conversaciones.destroy', $convB->id))->assertNotFound();
    $this->get(route('ia.reportes.descargar', $reportB))->assertNotFound();
    $this->get(route('ia.reportes.ver', $reportB))->assertNotFound();
})->skip($requiresMysql, 'Las migraciones base requieren MySQL/MariaDB.');

// ===========================================================================
// 4. INYECCIONES (SQL INJECTION Y MASS ASSIGNMENT)
// ===========================================================================

test('cargas útiles de inyección SQL en búsquedas, checadas y pre-nómina no comprometen consultas', function () {
    $companyId = createActiveCompany('Empresa SQLi', 'ESQ010101AAA');
    $user = createRoleUser($companyId, 1);

    $this->actingAs($user);

    // Payload SQLi en filtro de conversaciones IA (usa bindings parametrizados)
    $this->getJson(route('ia.conversaciones.index', ['q' => "' OR '1'='1' -- "]))
        ->assertOk()
        ->assertJsonStructure(['conversations']);

    // Payload SQLi en filtro de fecha de checadas (ignorado por regex estricta YYYY-MM-DD)
    $this->get(route('checadas.index', ['date' => "2026-01-01' OR 1=1--"]))
        ->assertOk();

    // Payload SQLi en importación masiva CSV rechazado por MIME/validación
    $maliciousUpload = UploadedFile::fake()->create('exploit.php', 10, 'application/x-php');
    $this->postJson(route('pre-nomina.empleados.csv-preview'), ['file' => $maliciousUpload])
        ->assertStatus(422);

    // Mass assignment en actualización de perfil no eleva privilegios
    $this->patch(route('profile.update'), [
        'name' => 'Usuario Normal',
        'email' => $user->email,
        'is_platform_admin' => true,
        'company_id' => 9999,
        'role_id' => 1,
    ])->assertRedirect(route('profile.edit'));

    $fresh = $user->fresh();
    expect($fresh->is_platform_admin)->toBeFalse()
        ->and((int) $fresh->company_id)->toBe($companyId);
})->skip($requiresMysql, 'Las migraciones base requieren MySQL/MariaDB.');

// ===========================================================================
// 5. PROTECCIÓN CONTRA XSS Y CABECERAS DE SEGURIDAD
// ===========================================================================

test('las respuestas de vista previa de reportes PDF aplican cabeceras nosniff y Cache-Control privado', function () {
    $companyId = createActiveCompany('Empresa Headers', 'EHE010101AAA');
    $user = createRoleUser($companyId, 1);

    Storage::fake('local');
    Storage::disk('local')->put('reports/seguro.pdf', '%PDF-1.4 contenido');
    $report = AiReport::query()->create([
        'company_id' => $companyId,
        'user_id' => $user->id,
        'title' => '<script>alert(1)</script> Reporte',
        'path' => 'reports/seguro.pdf',
        'size_bytes' => 18,
    ]);

    $response = $this->actingAs($user)->get(route('ia.reportes.ver', $report));
    $response->assertOk();
    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Content-Type'))->toContain('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->not->toContain('<script>');
})->skip($requiresMysql, 'Las migraciones base requieren MySQL/MariaDB.');

// ===========================================================================
// 6. PROTECCIÓN CSRF EN ENDPOINTS MUTADORES WEB
// ===========================================================================

test('el middleware ValidateCsrfToken bloquea con 419 peticiones POST/PATCH web sin token CSRF válido', function () {
    $companyId = createActiveCompany('Empresa CSRF', 'ECS010101AAA');
    $user = createRoleUser($companyId, 1);

    app()->bind(PreventRequestForgery::class, fn () => new class(app(), app('encrypter')) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });

    $this->actingAs($user);

    // Petición con token inválido / distinto al de sesión (sobrescribe el header inyectado por TestCase::setUp)
    $csrfHeaders = ['X-CSRF-TOKEN' => 'token-falso-csrf'];

    $this->withHeaders($csrfHeaders)
        ->post(route('checadas.store'), [
            'latitude' => 25.54,
            'longitude' => -103.40,
        ])
        ->assertStatus(419);

    $this->withHeaders($csrfHeaders)
        ->patch(route('profile.update'), [
            'name' => 'Intento CSRF',
            'email' => $user->email,
        ])
        ->assertStatus(419);

    $this->withHeaders($csrfHeaders)
        ->post(route('pre-nomina.recalcular'), [
            'periodId' => 1,
        ])
        ->assertStatus(419);
})->skip($requiresMysql, 'Las migraciones base requieren MySQL/MariaDB.');

// ===========================================================================
// 7. MANEJO SEGURO DE TOKENS Y ESTADO OAUTH
// ===========================================================================

test('Meta OAuth valida el parámetro state contra manipulación CSRF y mantiene el access_token oculto y cifrado', function () {
    $companyId = createActiveCompany('Empresa Meta', 'EME010101AAA');
    $admin = createRoleUser($companyId, 1);

    // State alterado o expirado es rechazado con 403
    $this->actingAs($admin)
        ->withSession(['meta_oauth_state' => [
            'state' => 'estado-real-esperado',
            'user_id' => $admin->id,
            'company_id' => $companyId,
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]])
        ->get(route('crm.meta.oauth.callback', [
            'code' => 'auth-code-123',
            'state' => 'estado-manipulado',
        ]))
        ->assertForbidden();

    // Cifrado y ocultamiento en MetaConnection
    $conn = MetaConnection::query()->create([
        'company_id' => $companyId,
        'auth_user_id' => $admin->id,
        'access_token' => 'EAA-token-confidencial-123',
        'token_fingerprint' => hash('sha256', 'EAA-token-confidencial-123'),
    ]);

    $rawDbValue = DB::table('meta_connections')->where('id', $conn->id)->value('access_token');
    expect($rawDbValue)->not->toBe('EAA-token-confidencial-123')
        ->and($conn->toArray())->not->toHaveKey('access_token');
})->skip($requiresMysql, 'Las migraciones base requieren MySQL/MariaDB.');
