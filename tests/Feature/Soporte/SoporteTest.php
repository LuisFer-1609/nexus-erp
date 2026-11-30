<?php

use App\Models\User;
use App\Support\ActiveCompany;
use Illuminate\Support\Facades\DB;

function soporteUser(): User
{
    return User::factory()->create([
        'is_support' => true,
        'company_id' => null,
        'role_id' => null,
        'email_verified_at' => now(),
        'password_set_at' => now(),
    ]);
}

function empresa(string $rfc): int
{
    return (int) DB::table('companies')->insertGetId(['name' => 'Empresa '.$rfc, 'rfc' => $rfc, 'is_active' => true]);
}

test('el soporte entra sin RFC y primero elige empresa', function () {
    $soporte = soporteUser();
    $this->post('/login', ['rfc' => '', 'email' => $soporte->email, 'password' => 'password'])->assertRedirect();
    $this->assertAuthenticatedAs($soporte);

    $this->actingAs($soporte)->get('/dashboard')->assertRedirect(route('soporte.index'));
    $this->actingAs($soporte)->get('/home')->assertRedirect(route('soporte.index'));
});

test('el soporte consulta la empresa que eligió y solo esa', function () {
    $a = empresa('AAA010101AA1');
    $b = empresa('BBB010101BB2');
    $soporte = soporteUser();

    $this->actingAs($soporte)->post(route('soporte.seleccionar'), ['company_id' => $b])->assertRedirect(route('dashboard'));
    expect(ActiveCompany::of($soporte->fresh()))->toBe($b);

    $this->actingAs($soporte)->get('/dashboard')->assertOk();

    $this->actingAs($soporte)->post(route('soporte.seleccionar'), ['company_id' => $a]);
    expect(ActiveCompany::of($soporte->fresh()))->toBe($a);
});

test('el soporte no puede elegir una empresa inactiva ni inexistente', function () {
    $inactiva = (int) DB::table('companies')->insertGetId(['name' => 'Inactiva', 'rfc' => 'INA010101AA1', 'is_active' => false]);
    $soporte = soporteUser();

    $this->actingAs($soporte)->post(route('soporte.seleccionar'), ['company_id' => $inactiva])->assertSessionHasErrors('company_id');
    $this->actingAs($soporte)->post(route('soporte.seleccionar'), ['company_id' => 999999])->assertSessionHasErrors('company_id');
});

test('el soporte es de solo lectura: no puede escribir ni en el chat', function () {
    $id = empresa('CCC010101CC3');
    $soporte = soporteUser();
    $this->actingAs($soporte)->post(route('soporte.seleccionar'), ['company_id' => $id]);

    $this->actingAs($soporte)->postJson(route('ia.chat'), ['message' => 'hola'])->assertForbidden();
    $this->actingAs($soporte)->post('/admin/companies', ['name' => 'X', 'rfc' => 'XYZ010101AB1'])->assertForbidden();
});

test('quien no es soporte no ve la pantalla de elegir empresa', function () {
    $normal = User::factory()->forCompany('DDD010101DD4')->create();
    $this->actingAs($normal)->get('/soporte/empresas')->assertForbidden();
});
