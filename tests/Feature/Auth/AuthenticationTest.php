<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->forCompany()->create();

    $response = $this->post(route('login.store'), [
        'rfc' => 'ACM010101AB1',
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('app.home', absolute: false));
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->forCompany()->withTwoFactor()->create();

    $response = $this->post(route('login'), [
        'rfc' => 'ACM010101AB1',
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $response->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
});

test('rfc is matched ignoring case, spaces and hyphens', function () {
    $user = User::factory()->forCompany()->create();

    $this->post(route('login.store'), [
        'rfc' => ' acm-010101 ab1 ',
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
});

test('company users can not authenticate without the rfc of their active company', function (mixed $rfc, bool $active) {
    User::factory()->forCompany('OTR010101AB1')->create();
    $user = User::factory()->forCompany('ACM010101AB1', $active)->create();

    $this->post(route('login.store'), [
        'rfc' => $rfc,
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
})->with([
    'missing' => ['', true],
    'unknown' => ['ZZZ010101ZZ9', true],
    'another company' => ['OTR010101AB1', true],
    'not a string' => [['ACM010101AB1'], true],
    'inactive company' => ['ACM010101AB1', false],
]);

test('users without a company can not authenticate', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['rfc' => 'ACM010101AB1', 'email' => $user->email, 'password' => 'password']);

    $this->assertGuest();
});

test('platform administrators authenticate without rfc', function () {
    $admin = User::factory()->platformAdmin()->create();

    $this->post(route('login.store'), ['rfc' => '', 'email' => $admin->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($admin);
});

test('platform administrators can not authenticate through a company rfc', function () {
    $admin = User::factory()->platformAdmin()->forCompany()->create();

    $this->post(route('login.store'), ['rfc' => 'ACM010101AB1', 'email' => $admin->email, 'password' => 'password']);

    $this->assertGuest();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});

test('users are rate limited', function () {
    $user = User::factory()->create();

    RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
});

test('the active company name and rfc are shared with the interface', function () {
    $user = User::factory()->forCompany('VIS010101AB1')->create();

    $this->actingAs($user)->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.company', 'Empresa VIS010101AB1')
            ->where('auth.company_rfc', 'VIS010101AB1'));
});
