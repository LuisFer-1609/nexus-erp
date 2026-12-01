<?php

use App\Models\User;
use App\Notifications\CompanyInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

test('platform administrator can invite company users but cannot read company data', function () {
    Notification::fake();
    $admin = User::factory()->create(['is_platform_admin' => true]);
    $companyId = DB::table('companies')->insertGetId(['name' => 'Acme', 'rfc' => 'ACM010101AB1']);
    $roleId = DB::table('roles')->insertGetId(['name' => 'Administrador', 'created_at' => now()]);

    $this->actingAs($admin)->get('/admin')->assertOk();

    $this->actingAs($admin)->post('/admin/users', [
        'name' => 'Ana',
        'email' => 'ana@example.test',
        'company_id' => $companyId,
        'role_id' => $roleId,
    ])->assertRedirect();

    $user = User::query()->where('email', 'ana@example.test')->firstOrFail();
    expect($user->company_id)->toBe($companyId)
        ->and($user->password_set_at)->toBeNull()
        ->and(DB::table('users')->where('id', $user->erp_user_id)->value('company_id'))->toBe($companyId);
    Notification::assertSentTo($user, CompanyInvitation::class);
    $this->actingAs($admin)->get('/crm/leads')->assertForbidden();
    $user->forceFill(['email_verified_at' => now(), 'password_set_at' => now()])->save();
    $this->actingAs($user)->get('/admin')->assertForbidden();

    $otherCompanyId = DB::table('companies')->insertGetId(['name' => 'Otra empresa', 'rfc' => 'OTR010101AB1']);
    $this->actingAs($admin)->patch("/admin/users/{$user->id}", [
        'company_id' => $otherCompanyId,
        'role_id' => $roleId,
    ])->assertSessionHasErrors('company_id');
    expect($user->fresh()->company_id)->toBe($companyId);
});

test('invited user cannot sign in until setting a password', function () {
    $companyId = DB::table('companies')->insertGetId(['name' => 'Acme', 'rfc' => 'ACM010101AB1']);
    $roleId = DB::table('roles')->insertGetId(['name' => 'Marketing', 'created_at' => now()]);
    $user = User::factory()->create([
        'company_id' => $companyId,
        'role_id' => $roleId,
        'password' => Hash::make('Secure-Password-123!'),
        'password_set_at' => null,
        'email_verified_at' => null,
    ]);

    $this->post('/login', ['rfc' => 'ACM010101AB1', 'email' => $user->email, 'password' => 'Secure-Password-123!'])
        ->assertSessionHasErrors();

    $token = Password::broker()->createToken($user);
    $this->post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'New-Secure-Password-123!',
        'password_confirmation' => 'New-Secure-Password-123!',
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->password_set_at)->not->toBeNull()
        ->and($user->fresh()->email_verified_at)->not->toBeNull();
});

test('company rfc is required, valid and unique', function () {
    $admin = User::factory()->platformAdmin()->create();

    $this->actingAs($admin)->post('/admin/companies', ['name' => 'Acme', 'rfc' => 'acm-010101-ab1'])
        ->assertSessionHasNoErrors();
    expect(DB::table('companies')->where('name', 'Acme')->value('rfc'))->toBe('ACM010101AB1');

    foreach (['', 'ABC', 'ABC991399AB1', 'XAXX010101000', 'ACM010101AB1'] as $rfc) {
        $this->actingAs($admin)->post('/admin/companies', ['name' => 'Otra', 'rfc' => $rfc])
            ->assertSessionHasErrors('rfc');
    }

    $id = DB::table('companies')->insertGetId(['name' => 'Sin RFC']);
    $this->actingAs($admin)->patch("/admin/companies/{$id}", ['rfc' => 'ACM010101AB1'])->assertSessionHasErrors('rfc');
    $this->actingAs($admin)->patch("/admin/companies/{$id}", ['rfc' => 'SIN010101AB1'])->assertSessionHasNoErrors();
    expect(DB::table('companies')->where('id', $id)->value('rfc'))->toBe('SIN010101AB1');

    $this->actingAs(User::factory()->forCompany('USR010101AB1')->create())
        ->patch("/admin/companies/{$id}", ['rfc' => 'HAK010101AB1'])->assertForbidden();
});

test('platform administrator can auto-generate company email, secure password and credentials txt with RFC', function () {
    Notification::fake();
    $admin = User::factory()->platformAdmin()->create();
    $companyId = DB::table('companies')->insertGetId(['name' => 'Acme Tech', 'rfc' => 'ACM010101AB1', 'is_active' => true]);
    $roleId = DB::table('roles')->insertGetId(['name' => 'Recursos Humanos', 'created_at' => now()]);

    $response = $this->actingAs($admin)->post('/admin/users', [
        'name' => 'Sofía Ramírez',
        'company_id' => $companyId,
        'role_id' => $roleId,
        'position_name' => 'Coordinadora RH',
        'company_domain_name' => 'Acme Tech',
        'auto_email' => true,
        'generate_password' => true,
    ])->assertRedirect();

    $user = User::query()->where('email', 'sofia.coordinadora-rh@acmetech.com')->firstOrFail();
    expect($user->company_id)->toBe($companyId)
        ->and($user->password_set_at)->not->toBeNull()
        ->and($user->email_verified_at)->not->toBeNull();

    Notification::assertNotSentTo($user, CompanyInvitation::class);
    $response->assertSessionHas('success');
});
