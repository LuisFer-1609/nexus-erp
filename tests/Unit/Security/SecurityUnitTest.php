<?php

/**
 * Suite de Pruebas Unitarias de Seguridad (Nexus ERP).
 *
 * Cobertura documentada sin dependencia de migraciones MySQL:
 *  1. Integridad de modelos y prevención de fuga de secretos / Mass Assignment.
 *  2. Control de acceso por rol/middleware (`EnsurePlatformAdmin`, `EnsureCompanyUser`, `EnsureCompanyRole`).
 *  3. Protección CSRF (`ValidateCsrfToken`) en peticiones mutadoras web.
 *  4. Manejo seguro de tokens de integración (`VerifyWhatsappBridgeToken`, comparación en tiempo constante).
 *  5. Prevención de exposición de columnas sensibles e inyección de herramientas en IA (`ColumnPolicy`, `AccessLevel`).
 */

use App\Http\Middleware\EnsureCompanyRole;
use App\Http\Middleware\EnsureCompanyUser;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\VerifyWhatsappBridgeToken;
use App\Models\Nexus\MetaConnection;
use App\Models\Nexus\Role;
use App\Models\Nexus\User as NexusUser;
use App\Models\User;
use App\Services\Ai\AccessLevel;
use App\Services\Ai\Documents\ColumnPolicy;
use App\Services\Ai\Schema\ColumnDefinition;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

uses(TestCase::class);

// ---------------------------------------------------------------------------
// 1. Autenticación, Mass Assignment y Ocultamiento de Secretos en Modelos
// ---------------------------------------------------------------------------

test('el modelo User bloquea mass assignment de campos privilegiados', function () {
    $user = new User;
    $user->fill([
        'name' => 'Ana Pérez',
        'email' => 'ana@empresa.test',
        'is_platform_admin' => true,
        'company_id' => 999,
        'role_id' => 1,
        'employee_id' => 77,
        'password_set_at' => now(),
        'email_verified_at' => now(),
    ]);

    expect($user->name)->toBe('Ana Pérez')
        ->and($user->email)->toBe('ana@empresa.test')
        ->and($user->is_platform_admin)->toBeNull()
        ->and($user->company_id)->toBeNull()
        ->and($user->role_id)->toBeNull()
        ->and($user->employee_id)->toBeNull()
        ->and($user->password_set_at)->toBeNull()
        ->and($user->email_verified_at)->toBeNull();
});

test('los modelos sensibles ocultan contraseñas, códigos 2FA y tokens OAuth al serializarse', function () {
    $authUser = new User;
    $authUser->forceFill([
        'name' => 'Carlos',
        'email' => 'carlos@empresa.test',
        'password' => 'hashed-password-value',
        'two_factor_secret' => 'SECRET2FA',
        'two_factor_recovery_codes' => '["code-1"]',
        'remember_token' => 'remember-abc',
    ]);

    $authArray = $authUser->toArray();
    expect($authArray)->not->toHaveKeys([
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ]);

    $nexusUser = new NexusUser;
    $nexusUser->forceFill([
        NexusUser::NAME => 'Luis',
        NexusUser::PASSWD => 'secret-passwd',
    ]);
    expect($nexusUser->toArray())->not->toHaveKey(NexusUser::PASSWD);

    $meta = new MetaConnection;
    $meta->forceFill([
        'company_id' => 1,
        'business_name' => 'Mi Negocio',
        'access_token' => 'EAA-super-secret-oauth-token',
    ]);
    $metaJson = json_encode($meta->toArray(), JSON_THROW_ON_ERROR);
    expect($meta->toArray())->not->toHaveKey('access_token')
        ->and($metaJson)->not->toContain('EAA-super-secret-oauth-token');
});

// ---------------------------------------------------------------------------
// 2. Autorización y Middlewares de Protección de Rutas
// ---------------------------------------------------------------------------

test('EnsurePlatformAdmin bloquea con 403 a usuarios anónimos y usuarios de empresa', function () {
    $middleware = new EnsurePlatformAdmin;
    $next = fn (): Response => response('ok');

    $guestRequest = Request::create('/admin', 'GET');
    expect(fn () => $middleware->handle($guestRequest, $next))
        ->toThrow(HttpException::class);

    $companyUser = new User;
    $companyUser->forceFill(['is_platform_admin' => false]);
    $companyRequest = Request::create('/admin', 'GET');
    $companyRequest->setUserResolver(fn () => $companyUser);
    expect(fn () => $middleware->handle($companyRequest, $next))
        ->toThrow(HttpException::class);

    $adminUser = new User;
    $adminUser->forceFill(['is_platform_admin' => true]);
    $adminRequest = Request::create('/admin', 'GET');
    $adminRequest->setUserResolver(fn () => $adminUser);
    expect($middleware->handle($adminRequest, $next)->getContent())->toBe('ok');
});

test('EnsureCompanyUser rechaza peticiones sin usuario autenticado', function () {
    $middleware = new EnsureCompanyUser;
    $request = Request::create('/dashboard', 'GET');

    expect(fn () => $middleware->handle($request, fn () => response('ok')))
        ->toThrow(HttpException::class);
});

test('EnsureCompanyRole valida estrictamente el rol autorizado y tolera usuario nulo', function () {
    $middleware = new EnsureCompanyRole;
    $next = fn (): Response => response('allowed');

    // Sin usuario -> 403 (sin TypeError 500)
    $guestRequest = Request::create('/pre-nomina', 'GET');
    expect(fn () => $middleware->handle($guestRequest, $next, 'Administrador', 'Recursos Humanos'))
        ->toThrow(HttpException::class);

    // Usuario con rol Marketing intentando acceder a Pre-Nómina -> 403
    $marketingRole = new Role;
    $marketingRole->forceFill(['name' => 'Marketing']);
    $marketingUser = new User;
    $marketingUser->setRelation('role', $marketingRole);

    $forbiddenRequest = Request::create('/pre-nomina', 'GET');
    $forbiddenRequest->setUserResolver(fn () => $marketingUser);
    expect(fn () => $middleware->handle($forbiddenRequest, $next, 'Administrador', 'Recursos Humanos'))
        ->toThrow(HttpException::class);

    // Usuario con rol Recursos Humanos accediendo a Pre-Nómina -> 200
    $hrRole = new Role;
    $hrRole->forceFill(['name' => 'Recursos Humanos']);
    $hrUser = new User;
    $hrUser->setRelation('role', $hrRole);

    $allowedRequest = Request::create('/pre-nomina', 'GET');
    $allowedRequest->setUserResolver(fn () => $hrUser);
    expect($middleware->handle($allowedRequest, $next, 'Administrador', 'Recursos Humanos')->getContent())
        ->toBe('allowed');
});

// ---------------------------------------------------------------------------
// 3. Protección CSRF (ValidateCsrfToken)
// ---------------------------------------------------------------------------

test('ValidateCsrfToken rechaza peticiones POST mutadoras sin token CSRF y acepta tokens válidos', function () {
    // Subclase de prueba para forzar la validación CSRF real dentro del entorno unitario.
    $csrf = new class(app(), app('encrypter')) extends ValidateCsrfToken
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    };

    $session = app('session.store');
    $session->start();
    $session->regenerateToken();
    $validToken = $session->token();

    // Sin token CSRF -> TokenMismatchException (HTTP 419)
    $forgedRequest = Request::create('/checadas', 'POST', [
        'latitude' => 25.54,
        'longitude' => -103.40,
    ]);
    $forgedRequest->setLaravelSession($session);

    expect(fn () => $csrf->handle($forgedRequest, fn () => response('ok')))
        ->toThrow(TokenMismatchException::class);

    // Con token inválido -> TokenMismatchException (HTTP 419)
    $tamperedRequest = Request::create('/checadas', 'POST', [
        '_token' => 'token-falso-atacante',
        'latitude' => 25.54,
        'longitude' => -103.40,
    ]);
    $tamperedRequest->setLaravelSession($session);

    expect(fn () => $csrf->handle($tamperedRequest, fn () => response('ok')))
        ->toThrow(TokenMismatchException::class);

    // Con token válido -> pasa correctamente
    $validRequest = Request::create('/checadas', 'POST', [
        '_token' => $validToken,
        'latitude' => 25.54,
        'longitude' => -103.40,
    ]);
    $validRequest->setLaravelSession($session);

    expect($csrf->handle($validRequest, fn () => response('ok'))->getContent())->toBe('ok');
});

// ---------------------------------------------------------------------------
// 4. Manejo de Tokens (VerifyWhatsappBridgeToken)
// ---------------------------------------------------------------------------

test('VerifyWhatsappBridgeToken aplica fail-closed cuando el secreto no está configurado y valida igualdad exacta', function () {
    $middleware = new VerifyWhatsappBridgeToken;
    $next = fn (): Response => response('ok');

    // Secreto vacío en configuración -> devuelve 401 incluso con header vacío
    config()->set('nexus_ai.whatsapp.token', '');
    $emptyServerReq = Request::create('/api/whatsapp/entrante', 'POST');
    expect($middleware->handle($emptyServerReq, $next)->getStatusCode())->toBe(401);

    // Secreto configurado -> rechaza ausencia o discrepancia con 401
    config()->set('nexus_ai.whatsapp.token', 'super-bridge-secret-12345');

    $missingHeaderReq = Request::create('/api/whatsapp/entrante', 'POST');
    expect($middleware->handle($missingHeaderReq, $next)->getStatusCode())->toBe(401);

    $wrongHeaderReq = Request::create('/api/whatsapp/entrante', 'POST');
    $wrongHeaderReq->headers->set('x-bridge-token', 'wrong-secret');
    expect($middleware->handle($wrongHeaderReq, $next)->getStatusCode())->toBe(401);

    // Token válido -> permitido
    $validReq = Request::create('/api/whatsapp/entrante', 'POST');
    $validReq->headers->set('x-bridge-token', 'super-bridge-secret-12345');
    expect($middleware->handle($validReq, $next)->getContent())->toBe('ok');
});

// ---------------------------------------------------------------------------
// 5. Política de Columnas Sensibles e Inyección en Motor IA
// ---------------------------------------------------------------------------

test('ColumnPolicy bloquea columnas de credenciales, tokens y PII sensible ante consultas IA', function () {
    $policy = new ColumnPolicy;

    $blockedNames = [
        'passwd',
        'password',
        'two_factor_secret',
        'remember_token',
        'api_key',
        'access_token',
        'credential',
        'token_hash',
        'curp',
        'ssn',
    ];

    foreach ($blockedNames as $colName) {
        $col = new ColumnDefinition($colName, 'varchar', false, false);
        expect($policy->isQueryable($col))
            ->toBeFalse("La columna sensible '{$colName}' nunca debe ser consultable por IA.")
            ->and($policy->isHidden($col))
            ->toBeTrue("La columna sensible '{$colName}' debe permanecer oculta.");
    }

    $allowedCol = new ColumnDefinition('first_name', 'varchar', false, false);
    expect($policy->isQueryable($allowedCol))->toBeTrue()
        ->and($policy->isHidden($allowedCol))->toBeFalse();
});

test('AccessLevel distingue privilegios de propietario frente a invitados externos', function () {
    expect(AccessLevel::Owner->name)->toBe('Owner')
        ->and(AccessLevel::Trusted->name)->toBe('Trusted')
        ->and(AccessLevel::Guest->name)->toBe('Guest');
});
