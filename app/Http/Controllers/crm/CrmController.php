<?php

namespace App\Http\Controllers\crm;

use App\Http\Controllers\Controller;
use App\Services\Crm\Meta\MetaAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CrmController extends Controller
{
    public function clientes(): Response
    {
        return Inertia::render('crm/Clientes');
    }

    public function cliente(string $cliente): Response
    {
        return Inertia::render('crm/Cliente', [
            'clienteId' => $cliente,
        ]);
    }

    public function configuracion(Request $request, MetaAccess $access): Response
    {
        $connection = $access->connection($request);

        return Inertia::render('crm/Configuracion', [
            'hasConnection' => $connection !== null,
            'businessName' => $connection?->business_name,
            'metaConfigured' => (bool) (config('services.meta.app_id') && config('services.meta.app_secret')),
        ]);
    }
}
