<?php

namespace App\Http\Controllers\crm;

use App\Http\Controllers\Controller;
use App\Support\ActiveCompany;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LeadController extends Controller
{
    private const PRIORITIES = ['alta', 'media', 'baja'];

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'stage' => ['nullable', 'integer'],
            'source' => ['nullable', 'integer'],
            'responsible' => ['nullable', 'integer', 'min:0'],
            'priority' => ['nullable', Rule::in(self::PRIORITIES)],
        ]);

        $query = $this->leadRows($company);
        foreach (['source' => 'l.lead_source_id', 'priority' => 'l.priority'] as $filter => $column) {
            if (isset($filters[$filter])) {
                $query->where($column, $filters[$filter]);
            }
        }
        if (isset($filters['responsible'])) {
            (int) $filters['responsible'] === 0
                ? $query->whereNull('l.responsible_user_id')
                : $query->where('l.responsible_user_id', $filters['responsible']);
        }
        if (isset($filters['q'])) {
            $term = '%'.$filters['q'].'%';
            $query->where(fn (Builder $search) => $search
                ->whereLike('l.full_name', $term)
                ->orWhereLike('l.email', $term)
                ->orWhereLike('l.phone', $term)
                ->orWhereLike('l.code', $term)
                ->orWhereLike('c.name', $term)
                ->orWhereLike('l.meta_campaign_id', $term));
        }
        $stageCounts = (clone $query)->select('l.lead_stage_id')
            ->selectRaw('COUNT(*) as total')->groupBy('l.lead_stage_id')->pluck('total', 'lead_stage_id');
        if (isset($filters['stage'])) {
            $query->where('l.lead_stage_id', $filters['stage']);
        }

        $leads = $query
            ->selectSub(DB::table('activities as a')->whereColumn('a.lead_id', 'l.id')
                ->whereNull('a.deleted_at')->selectRaw('MAX(a.occurred_at)'), 'last_activity')
            ->selectSub(DB::table('tasks as t')->whereColumn('t.lead_id', 'l.id')
                ->whereNull('t.deleted_at')->whereNull('t.completed_at')->where('t.status', 'pendiente')
                ->selectRaw('MIN(t.due_at)'), 'next_action')
            ->orderByRaw('COALESCE(last_activity, l.created_at) DESC')
            ->orderByDesc('l.id')->paginate(25)->withQueryString();
        $labels = DB::table('lead_labels')->whereIn('lead_id', $leads->getCollection()->pluck('id'))
            ->orderBy('id')->get(['id', 'lead_id', 'name'])->groupBy('lead_id');
        $leads->through(function (\stdClass $lead) use ($labels) {
            $lead->labels = $labels->get($lead->id, []);

            return $lead;
        });

        return Inertia::render('crm/Leads', [
            'leads' => $leads,
            'filters' => $filters,
            'stages' => DB::table('lead_stages')->whereNull('deleted_at')->orderBy('position')->get(['id', 'name']),
            'sources' => DB::table('lead_sources')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'code']),
            'responsibles' => DB::table('users')->where('company_id', $company)->whereNull('deleted_at')
                ->orderBy('name')->get(['id', 'name', 'last_name']),
            'stageCounts' => (object) $stageCounts->all(),
            'canEdit' => ! $request->user()->is_support,
        ]);
    }

    public function show(Request $request, int $lead): JsonResponse
    {
        $company = $this->company($request);
        $detail = $this->leadRows($company)->where('l.id', $lead)->first();
        abort_if($detail === null, 404);

        return response()->json([
            'lead' => $detail,
            'labels' => DB::table('lead_labels')->where('lead_id', $lead)->orderBy('id')->get(['id', 'name']),
            'activities' => DB::table('activities as a')
                ->leftJoin('users as u', fn ($join) => $join->on('u.id', '=', 'a.user_id')->where('u.company_id', $company))
                ->where('a.lead_id', $lead)->whereNull('a.deleted_at')
                ->orderByDesc('a.occurred_at')->orderByDesc('a.id')
                ->get(['a.id', 'a.activity_type', 'a.description', 'a.occurred_at', 'u.name as author', 'u.last_name as author_last_name']),
            'tasks' => DB::table('tasks')->where('lead_id', $lead)->whereNull('deleted_at')->orderBy('due_at')
                ->get(['id', 'title', 'description', 'due_at', 'status', 'completed_at']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $this->company($request);
        $data = $request->validate([
            ...$this->contactRules(),
            'lead_source_id' => ['required', 'integer', Rule::exists('lead_sources', 'id')->whereNull('deleted_at')],
            ...$this->trackingRules($company),
        ]);
        DB::table('leads')->insert([
            ...$data,
            'company_id' => $company,
            'created_user_id' => $request->user()->erp_user_id,
            'created_at' => now(),
        ]);

        return to_route('crm.leads');
    }

    public function update(Request $request, int $lead): RedirectResponse
    {
        $record = $this->scopedLead($request, $lead);
        $data = $request->validate($this->trackingRules($this->company($request)));
        $record->update([...$data, 'updated_at' => now(), 'updated_user_id' => $request->user()->erp_user_id]);

        return back();
    }

    public function updateContact(Request $request, int $lead): RedirectResponse
    {
        $record = $this->scopedLead($request, $lead);
        $data = $request->validate($this->contactRules());
        $record->update([...$data, 'updated_at' => now(), 'updated_user_id' => $request->user()->erp_user_id]);

        return back();
    }

    public function comment(Request $request, int $lead): RedirectResponse
    {
        $this->scopedLead($request, $lead);
        $data = $request->validate(['comment' => ['required', 'string', 'max:4000']]);
        $author = $request->user()->erp_user_id;
        DB::table('activities')->insert([
            'lead_id' => $lead,
            'user_id' => $author,
            'created_user_id' => $author,
            'activity_type' => 'nota',
            'description' => $data['comment'],
            'occurred_at' => now(),
            'created_at' => now(),
        ]);

        return back();
    }

    public function label(Request $request, int $lead): RedirectResponse
    {
        $this->scopedLead($request, $lead);
        $data = $request->validate(['name' => ['required', 'string', 'max:40']]);
        $name = Str::squish($data['name']);
        DB::table('lead_labels')->upsert([
            'lead_id' => $lead,
            'name' => $name,
            'normalized_name' => Str::lower($name),
        ], ['lead_id', 'normalized_name'], ['normalized_name']);

        return back();
    }

    public function removeLabel(Request $request, int $lead, int $label): RedirectResponse
    {
        $this->scopedLead($request, $lead);
        abort_unless(DB::table('lead_labels')->where('lead_id', $lead)->where('id', $label)->delete() > 0, 404);

        return back();
    }

    /** @return array<string, array<int, mixed>> */
    private function contactRules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private function trackingRules(int $company): array
    {
        return [
            'lead_stage_id' => ['required', 'integer', Rule::exists('lead_stages', 'id')->whereNull('deleted_at')],
            'priority' => ['nullable', Rule::in(self::PRIORITIES)],
            'responsible_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')
                ->where('company_id', $company)->whereNull('deleted_at')],
        ];
    }

    private function leadRows(int $company): Builder
    {
        return DB::table('leads as l')->where('l.company_id', $company)->whereNull('l.deleted_at')
            ->join('lead_stages as s', 's.id', '=', 'l.lead_stage_id')
            ->join('lead_sources as o', 'o.id', '=', 'l.lead_source_id')
            ->leftJoin('users as u', fn ($join) => $join->on('u.id', '=', 'l.responsible_user_id')->where('u.company_id', $company))
            ->leftJoin('campaigns as c', fn ($join) => $join->on('c.id', '=', 'l.campaign_id')->where('c.company_id', $company))
            ->select('l.id', 'l.code', 'l.full_name', 'l.email', 'l.phone', 'l.priority', 'l.lead_stage_id', 'l.responsible_user_id',
                'l.meta_page_id', 'l.meta_form_id', 'l.meta_campaign_id', 'l.created_at', 's.name as stage', 's.code as stage_code',
                'o.name as source', 'u.name as responsible', 'u.last_name as responsible_last_name', 'c.name as campaign');
    }

    private function scopedLead(Request $request, int $lead): Builder
    {
        abort_if($request->user()->is_support, 403);
        $record = DB::table('leads')->where('company_id', $this->company($request))->whereNull('deleted_at')->where('id', $lead);
        abort_unless($record->exists(), 404);

        return $record;
    }

    private function company(Request $request): int
    {
        $company = ActiveCompany::of($request->user());
        abort_if($company === null, 403);

        return $company;
    }
}
