<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Support\Rfc;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['rfc' => Rfc::normalize($request->input('rfc'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'rfc' => $this->rfcRules(),
        ], $this->messages());

        DB::table('companies')->insert(['name' => trim($data['name']), 'rfc' => $data['rfc'], 'is_active' => true]);

        return back()->with('success', 'Empresa creada.');
    }

    public function update(Request $request, int $company): RedirectResponse
    {
        abort_unless(DB::table('companies')->where('id', $company)->exists(), 404);

        $request->merge(['rfc' => Rfc::normalize($request->input('rfc'))]);
        $data = $request->validate(['rfc' => $this->rfcRules($company)], $this->messages());

        DB::table('companies')->where('id', $company)->update($data);

        return back()->with('success', 'RFC actualizado.');
    }

    /** @return list<mixed> */
    private function rfcRules(?int $ignoreId = null): array
    {
        return [
            'required',
            'string',
            'regex:'.Rfc::PATTERN,
            Rule::notIn(Rfc::GENERIC),
            Rule::unique('companies', 'rfc')->ignore($ignoreId),
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'rfc.required' => 'El RFC es obligatorio.',
            'rfc.regex' => 'El RFC no tiene un formato válido.',
            'rfc.not_in' => 'Un RFC genérico no identifica a la empresa.',
            'rfc.unique' => 'Ya existe una empresa con ese RFC.',
        ];
    }
}
