<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

test('a company can register, filter and follow up on a lead from messaging', function () {
    $this->withoutVite();

    $company = DB::table('companies')->insertGetId(['name' => 'Empresa']);
    $otherCompany = DB::table('companies')->insertGetId(['name' => 'Otra empresa']);
    $role = DB::table('roles')->insertGetId(['name' => 'Marketing']);
    $erpUser = DB::table('users')->insertGetId([
        'company_id' => $company, 'role_id' => $role, 'name' => 'Andrea', 'passwd' => 'unused',
    ]);
    $foreignUser = DB::table('users')->insertGetId([
        'company_id' => $otherCompany, 'role_id' => $role, 'name' => 'Otro', 'passwd' => 'unused',
    ]);
    $user = User::factory()->create(['company_id' => $company, 'role_id' => $role, 'erp_user_id' => $erpUser]);
    $stage = DB::table('lead_stages')->insertGetId(['code' => 'prueba', 'name' => 'En seguimiento', 'position' => 1]);
    $source = DB::table('lead_sources')->where('code', 'whatsapp')->value('id');
    $tracking = ['lead_stage_id' => $stage, 'priority' => 'alta', 'responsible_user_id' => $erpUser];

    $this->actingAs($user)->post('/crm/leads', [
        ...$tracking, 'full_name' => 'Prospecto de WhatsApp', 'lead_source_id' => $source,
    ])->assertRedirect('/crm/leads')->assertSessionHasNoErrors();
    $lead = DB::table('leads')->where('company_id', $company)->value('id');
    $otherLead = DB::table('leads')->insertGetId([
        'company_id' => $otherCompany, 'lead_source_id' => $source, 'lead_stage_id' => $stage, 'full_name' => 'Otro prospecto',
    ]);
    $endpoint = '/crm/leads/'.$lead;
    $contact = [
        'full_name' => 'Prospecto actualizado',
        'email' => 'contacto@example.test',
        'phone' => '+52 55 1234 5678',
    ];

    $this->from('/crm/leads')->patch($endpoint.'/contact', $contact)
        ->assertRedirect('/crm/leads')->assertSessionHasNoErrors();
    $this->patchJson($endpoint.'/contact', [...$contact, 'email' => 'correo inválido'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->patchJson('/crm/leads/'.$otherLead.'/contact', $contact)->assertNotFound();

    $this->post($endpoint.'/comments', ['comment' => 'Pidió una cotización.'])->assertRedirect();
    $this->post($endpoint.'/labels', ['name' => 'Por cotizar'])->assertRedirect();
    $this->post($endpoint.'/labels', ['name' => 'por  cotizar'])->assertRedirect();
    $this->getJson($endpoint)->assertOk()
        ->assertJsonPath('lead.full_name', $contact['full_name'])
        ->assertJsonPath('lead.email', $contact['email'])
        ->assertJsonPath('lead.phone', $contact['phone'])
        ->assertJsonPath('lead.source', 'WhatsApp')
        ->assertJsonCount(1, 'labels')
        ->assertJsonPath('activities.0.description', 'Pidió una cotización.')
        ->assertJsonPath('activities.0.author', 'Andrea');

    $this->get('/crm/leads?q=Prospecto&priority=alta')->assertInertia(fn ($page) => $page
        ->component('crm/Leads')
        ->where('leads.total', 1)
        ->where('leads.data.0.full_name', $contact['full_name'])
        ->where('leads.data.0.labels.0.name', 'Por cotizar')
        ->where('stageCounts.'.$stage, 1));

    $label = DB::table('lead_labels')->where('lead_id', $lead)->value('id');
    $this->getJson('/crm/leads/'.$otherLead)->assertNotFound();
    $this->postJson('/crm/leads/'.$otherLead.'/comments', ['comment' => 'Comentario'])->assertNotFound();
    $this->patchJson($endpoint, [...$tracking, 'responsible_user_id' => $foreignUser])
        ->assertUnprocessable()->assertJsonValidationErrors('responsible_user_id');
    $this->delete($endpoint.'/labels/'.$label)->assertRedirect();
    $this->patch($endpoint.'/contact', ['full_name' => $contact['full_name'], 'email' => '', 'phone' => ''])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->getJson($endpoint)->assertJsonCount(0, 'labels')
        ->assertJsonPath('lead.email', null)->assertJsonPath('lead.phone', null);
});
