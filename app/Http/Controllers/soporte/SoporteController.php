<?php

namespace App\Http\Controllers\soporte;

use App\Http\Controllers\Controller;
use App\Models\Nexus\Company;
use App\Support\ActiveCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Usuario de soporte: elige la empresa que quiere consultar (solo lectura).
 */
class SoporteController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->is_support, 403);

        return Inertia::render('soporte/Empresas', [
            'companies' => Company::query()
                ->where(Company::IS_ACTIVE, true)
                ->orderBy(Company::NAME)
                ->get([Company::ID, Company::NAME, Company::RFC])
                ->map(fn (Company $c): array => ['id' => $c->id, 'name' => $c->name, 'rfc' => $c->rfc])
                ->values(),
            'selected' => ActiveCompany::selected(),
        ]);
    }

    public function select(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->is_support, 403);

        $data = $request->validate([
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')->where(Company::IS_ACTIVE, true)],
        ]);

        $request->session()->put(ActiveCompany::SESSION_KEY, (int) $data['company_id']);

        return redirect()->route('dashboard');
    }
}
