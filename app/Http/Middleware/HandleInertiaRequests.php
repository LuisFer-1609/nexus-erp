<?php

namespace App\Http\Middleware;

use App\Models\Nexus\Company;
use App\Support\ActiveCompany;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                'role' => $request->user()?->role?->name,
                'company' => $this->companyName($request),
                'company_rfc' => $this->companyRfc($request),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    private function companyName(Request $request): ?string
    {
        $user = $request->user();
        $id = ActiveCompany::of($user);

        return $id === null ? null : Company::query()->whereKey($id)->value('name');
    }

    private function companyRfc(Request $request): ?string
    {
        $user = $request->user();
        $id = ActiveCompany::of($user);

        return $id === null ? null : Company::query()->whereKey($id)->value('rfc');
    }
}
