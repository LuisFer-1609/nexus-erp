<?php

namespace App\Http\Controllers;

use App\Models\TimeCheck;
use App\Models\User;
use App\Services\TimeCheckAttendanceSync;
use App\Support\ActiveCompany;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        // El soporte puede consultar el CRM de la empresa que eligió.
        $canViewCrm = (bool) $user?->is_support || in_array($user?->role?->name, ['Administrador', 'Marketing'], true);
        $companyId = (int) ActiveCompany::of($user);
        $end = now()->startOfDay();
        $start = $end->copy()->subDays(29);
        $period = ['since' => $start->toDateString(), 'until' => $end->toDateString()];

        $lastCheck = $user instanceof User
            ? TimeCheck::query()
                ->where('user_id', $user->id)
                ->orderByDesc('checked_at')
                ->orderByDesc('id')
                ->first()
            : null;

        return Inertia::render('Dashboard', [
            'canViewCrm' => $canViewCrm,
            'period' => $period,
            // Campañas en vivo vienen de Meta desde el navegador; esto es la copia guardada.
            'savedCampaigns' => $canViewCrm ? $this->savedCampaigns($companyId, $period['since'], $period['until']) : [],
            'leadStats' => $canViewCrm ? $this->leadStats($companyId, $start, $end->copy()->addDay()) : null,
            'timeCheckShortcut' => [
                'nextIsEntry' => $lastCheck === null ? true : ! $lastCheck->is_entry,
                'linked' => $user instanceof User && app(TimeCheckAttendanceSync::class)->resolveEmployee($user) !== null,
                'lastCheck' => $lastCheck !== null ? ChecadasController::serialize($lastCheck) : null,
            ],
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function savedCampaigns(int $companyId, string $since, string $until): array
    {
        // Una fila por campaña: la copia guardada más reciente.
        return DB::table('meta_saved_campaigns as sc')
            ->join('meta_ad_accounts as a', fn ($join) => $join
                ->on('a.external_id', '=', 'sc.ad_account_id')
                ->on('a.company_id', '=', 'sc.company_id'))
            ->where('sc.company_id', $companyId)
            ->where('sc.period_start', $since)
            ->where('sc.period_end', $until)
            ->orderByDesc('sc.fetched_at')
            ->orderByDesc('sc.id')
            ->get([
                'sc.meta_campaign_id as id',
                'sc.name',
                'sc.status',
                'sc.effective_status',
                'sc.currency',
                'sc.metrics',
                'a.name as accountName',
            ])
            ->unique('id')
            ->values()
            ->map(fn ($row) => [
                'id' => $row->id,
                'name' => $row->name,
                'status' => $row->status,
                'effective_status' => $row->effective_status,
                'currency' => $row->currency,
                'accountName' => $row->accountName,
                'metrics' => json_decode((string) $row->metrics, true) ?? [],
            ])
            ->all();
    }

    /** @return array{total: int, byStage: array<int, array{name: string, count: int}>, bySource: array<int, array{name: string, count: int}>} */
    private function leadStats(int $companyId, CarbonInterface $start, CarbonInterface $endExclusive): array
    {
        $base = DB::table('leads')
            ->where('leads.company_id', $companyId)
            ->whereNull('leads.deleted_at')
            ->where('leads.created_at', '>=', $start)
            ->where('leads.created_at', '<', $endExclusive);

        return [
            'total' => (clone $base)->count(),
            'byStage' => (clone $base)
                ->join('lead_stages as s', 's.id', '=', 'leads.lead_stage_id')
                ->selectRaw('s.name as name, count(*) as count')
                ->groupBy('s.id', 's.name', 's.position')
                ->orderBy('s.position')
                ->get()
                ->map(static fn (object $row): array => ['name' => (string) $row->name, 'count' => (int) $row->count])
                ->all(),
            'bySource' => (clone $base)
                ->join('lead_sources as o', 'o.id', '=', 'leads.lead_source_id')
                ->selectRaw('o.name as name, count(*) as count')
                ->groupBy('o.id', 'o.name')
                ->orderByDesc('count')
                ->get()
                ->map(static fn (object $row): array => ['name' => (string) $row->name, 'count' => (int) $row->count])
                ->all(),
        ];
    }
}
