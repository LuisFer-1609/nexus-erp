<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $companyId = DB::table('companies')->insertGetId(['name' => 'Empresa']);
    $roleId = DB::table('roles')->insertGetId(['name' => 'Administrador', 'created_at' => now()]);
    $user = User::factory()->create(['company_id' => $companyId, 'role_id' => $roleId]);
    $this->withoutVite()->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('dashboard uses the same 30 days for saved campaigns and company leads', function () {
    $this->travelTo(now()->setDate(2026, 11, 27)->setTime(12, 0));
    $this->withoutVite();

    $companyId = DB::table('companies')->insertGetId(['name' => 'Empresa']);
    $otherCompanyId = DB::table('companies')->insertGetId(['name' => 'Otra empresa']);
    $roleId = DB::table('roles')->insertGetId(['name' => 'Administrador', 'created_at' => now()]);
    $user = User::factory()->create(['company_id' => $companyId, 'role_id' => $roleId]);
    $stageId = DB::table('lead_stages')->insertGetId(['code' => 'nuevo', 'name' => 'Nuevo', 'position' => 1]);
    $sourceId = DB::table('lead_sources')->insertGetId(['code' => 'meta', 'name' => 'Meta']);

    $lead = fn (int $company, string $createdAt) => [
        'company_id' => $company,
        'lead_source_id' => $sourceId,
        'lead_stage_id' => $stageId,
        'full_name' => 'Prospecto',
        'created_at' => $createdAt,
    ];
    DB::table('leads')->insert([
        $lead($companyId, '2026-10-29 00:00:00'),
        $lead($companyId, '2026-11-27 11:00:00'),
        $lead($companyId, '2026-10-28 23:59:59'),
        $lead($companyId, '2026-11-28 00:00:00'),
        $lead($otherCompanyId, now()->subDays(2)->toDateTimeString()),
    ]);

    DB::table('meta_ad_accounts')->insert([
        'company_id' => $companyId,
        'external_id' => '123',
        'name' => 'Cuenta',
    ]);
    $snapshot = [
        'company_id' => $companyId,
        'ad_account_id' => '123',
        'meta_campaign_id' => '456',
        'name' => 'Campaña',
        'currency' => 'MXN',
        'period_start' => '2026-10-29',
        'period_end' => '2026-11-27',
        'metrics' => json_encode(['spend' => '100']),
        'fetched_at' => now()->subHour(),
        'saved_by_auth_user_id' => $user->id,
    ];
    DB::table('meta_saved_campaigns')->insert([
        $snapshot,
        array_replace($snapshot, [
            'period_start' => '2026-11-21',
            'metrics' => json_encode(['spend' => '20']),
            'fetched_at' => now(),
        ]),
        array_replace($snapshot, [
            'meta_campaign_id' => '789',
            'period_end' => '2026-11-26',
        ]),
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('period.since', '2026-10-29')
            ->where('period.until', '2026-11-27')
            ->has('savedCampaigns', 1)
            ->where('savedCampaigns.0.id', '456')
            ->where('savedCampaigns.0.metrics.spend', '100')
            ->where('leadStats.total', 2)
            ->where('leadStats.byStage.0.name', 'Nuevo')
            ->where('leadStats.byStage.0.count', 2)
            ->where('leadStats.bySource.0.name', 'Meta')
            ->where('leadStats.bySource.0.count', 2));
});
