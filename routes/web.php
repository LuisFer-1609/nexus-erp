<?php

use App\Http\Controllers\admin\CompanyController;
use App\Http\Controllers\admin\CompanyUserController;
use App\Http\Controllers\admin\PlatformAdminController;
use App\Http\Controllers\ChecadasController;
use App\Http\Controllers\crm\CrmController;
use App\Http\Controllers\crm\LeadController;
use App\Http\Controllers\crm\MetaAssetController;
use App\Http\Controllers\crm\MetaCampaignController;
use App\Http\Controllers\crm\MetaConnectionController;
use App\Http\Controllers\crm\MetaLeadImportController;
use App\Http\Controllers\crm\MetaReadController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ia\IaActionController;
use App\Http\Controllers\ia\IaAttachmentController;
use App\Http\Controllers\ia\IaChatController;
use App\Http\Controllers\ia\IaConversationController;
use App\Http\Controllers\ia\IaReportController;
use App\Http\Controllers\ia\WhatsappController;
use App\Http\Controllers\preNomina\CatalogosController;
use App\Http\Controllers\preNomina\PreNominaController;
use App\Http\Controllers\soporte\SoporteController;
use App\Http\Middleware\EnsureCompanyRole;
use App\Http\Middleware\EnsureCompanyUser;
use App\Http\Middleware\EnsurePlatformAdmin;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('home', fn () => redirect()->route(auth()->user()->is_platform_admin ? 'admin.index' : (auth()->user()->is_support ? 'soporte.index' : 'dashboard')))->name('app.home');

    Route::get('soporte/empresas', [SoporteController::class, 'index'])->name('soporte.index');
    Route::post('soporte/empresa', [SoporteController::class, 'select'])->name('soporte.seleccionar');

    Route::prefix('admin')->name('admin.')->middleware(EnsurePlatformAdmin::class)->group(function () {
        Route::get('/', [PlatformAdminController::class, 'index'])->name('index');
        Route::post('companies', [CompanyController::class, 'store'])->name('companies.store');
        Route::patch('companies/{company}', [CompanyController::class, 'update'])->whereNumber('company')->name('companies.update');
        Route::post('users', [CompanyUserController::class, 'store'])->name('users.store');
        Route::patch('users/{user}', [CompanyUserController::class, 'update'])->name('users.update');
        Route::post('users/{user}/resend-invitation', [CompanyUserController::class, 'resend'])->name('users.resend');
    });

    Route::middleware(EnsureCompanyUser::class)->group(function () {
        Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::get('checadas', [ChecadasController::class, 'index'])->name('checadas.index');
        Route::post('checadas', [ChecadasController::class, 'store'])->name('checadas.store');
        Route::post('checadas/vincular-empleado', [ChecadasController::class, 'linkEmployee'])->name('checadas.link-employee');

        Route::prefix('crm')->name('crm.')->middleware(EnsureCompanyRole::class.':Administrador,Marketing')->group(function () {
            Route::get('meta/ad-accounts', [MetaReadController::class, 'adAccounts'])->name('meta.ad-accounts.index');
            Route::get('meta/oauth/redirect', [MetaConnectionController::class, 'redirect'])->name('meta.oauth.redirect');
            Route::get('meta/oauth/callback', [MetaConnectionController::class, 'callback'])->name('meta.oauth.callback');
            Route::get('meta/businesses', [MetaConnectionController::class, 'businesses'])->name('meta.businesses.index');
            Route::post('meta/business', [MetaConnectionController::class, 'selectBusiness'])->name('meta.business.select');
            Route::get('meta/pages', [MetaAssetController::class, 'pages'])->name('meta.pages.index');
            Route::post('meta/ad-accounts', [MetaAssetController::class, 'linkAccount'])->name('meta.ad-accounts.link');
            Route::delete('meta/ad-accounts/{accountId}', [MetaAssetController::class, 'unlinkAccount'])->name('meta.ad-accounts.unlink');
            Route::post('meta/pages', [MetaAssetController::class, 'linkPage'])->name('meta.pages.link');
            Route::get('meta/campaigns', [MetaCampaignController::class, 'list'])->name('meta.campaigns.index');
            Route::post('meta/campaigns/save', [MetaCampaignController::class, 'save'])->name('meta.campaigns.save');
            Route::post('meta/leads/import', [MetaLeadImportController::class, 'store'])->name('meta.leads.import');
            Route::get('campanas', [MetaCampaignController::class, 'index'])->name('campanas');
            Route::get('leads', [LeadController::class, 'index'])->name('leads');
            Route::post('leads', [LeadController::class, 'store'])->name('leads.store');
            Route::prefix('leads/{lead}')->whereNumber('lead')->name('leads.')->group(function () {
                Route::get('/', [LeadController::class, 'show'])->name('show');
                Route::patch('/', [LeadController::class, 'update'])->name('update');
                Route::patch('contact', [LeadController::class, 'updateContact'])->name('contact.update');
                Route::post('comments', [LeadController::class, 'comment'])->name('comments.store');
                Route::post('labels', [LeadController::class, 'label'])->name('labels.store');
                Route::delete('labels/{label}', [LeadController::class, 'removeLabel'])->whereNumber('label')->name('labels.destroy');
            });
            Route::get('clientes', [CrmController::class, 'clientes'])->name('clientes');
            Route::get('clientes/{cliente}', [CrmController::class, 'cliente'])->name('clientes.show');
            Route::get('configuracion', [CrmController::class, 'configuracion'])->middleware(EnsureCompanyRole::class.':Administrador')->name('configuracion');
        });

        Route::prefix('ia')->name('ia.')->group(function () {
            Route::inertia('asistente', 'ia/Asistente')->name('asistente');
            Route::post('chat', IaChatController::class)->middleware('throttle:30,1')->name('chat');
            Route::get('whatsapp', [WhatsappController::class, 'index'])->name('whatsapp');
            Route::post('whatsapp/iniciar', [WhatsappController::class, 'start'])->middleware('throttle:10,1')->name('whatsapp.iniciar');
            Route::get('whatsapp/estado', [WhatsappController::class, 'status'])->middleware('throttle:90,1')->name('whatsapp.estado');
            Route::delete('whatsapp', [WhatsappController::class, 'destroy'])->middleware('throttle:10,1')->name('whatsapp.desvincular');
            Route::patch('whatsapp/ajustes', [WhatsappController::class, 'updateSettings'])->middleware('throttle:20,1')->name('whatsapp.ajustes');
            Route::delete('whatsapp/chats/{chat}/acceso', [WhatsappController::class, 'revoke'])->middleware('throttle:30,1')->name('whatsapp.chats.revocar');
            Route::get('conversaciones', [IaConversationController::class, 'index'])->middleware('throttle:60,1')->name('conversaciones.index');
            Route::delete('conversaciones', [IaConversationController::class, 'destroyAll'])->middleware('throttle:10,1')->name('conversaciones.destroyAll');
            Route::get('conversaciones/{conversation}', [IaConversationController::class, 'show'])->middleware('throttle:60,1')->name('conversaciones.show');
            Route::delete('conversaciones/{conversation}', [IaConversationController::class, 'destroy'])->middleware('throttle:30,1')->name('conversaciones.destroy');
            Route::delete('conversaciones/{conversation}/mensajes/{message}', [IaConversationController::class, 'destroyMessage'])->middleware('throttle:60,1')->name('conversaciones.mensajes.destroy');
            Route::get('adjuntos/{attachment}', [IaAttachmentController::class, 'show'])->name('adjuntos.ver');
            Route::get('adjuntos/{attachment}/miniatura', [IaAttachmentController::class, 'thumbnail'])->middleware('throttle:120,1')->name('adjuntos.miniatura');
            Route::get('reportes/{report}', [IaReportController::class, 'download'])->name('reportes.descargar');
            Route::get('reportes/{report}/ver', [IaReportController::class, 'preview'])->name('reportes.ver');
            Route::get('reportes/{report}/miniatura', [IaReportController::class, 'thumbnail'])->middleware('throttle:120,1')->name('reportes.miniatura');
            Route::post('acciones/{action}/confirmar', [IaActionController::class, 'confirm'])->middleware('throttle:20,1')->name('acciones.confirmar');
            Route::post('acciones/{action}/cancelar', [IaActionController::class, 'cancel'])->middleware('throttle:20,1')->name('acciones.cancelar');
        });

        Route::prefix('pre-nomina')->name('pre-nomina.')->middleware(EnsureCompanyRole::class.':Administrador,Recursos Humanos')->group(function () {
            Route::get('/', [PreNominaController::class, 'index'])->name('index');
            Route::get('empleados', [PreNominaController::class, 'empleados'])->name('empleados');
            Route::post('empleados', [PreNominaController::class, 'storeEmpleado'])->name('empleados.store');
            Route::put('empleados/{employee}', [PreNominaController::class, 'updateEmpleado'])->name('empleados.update');
            Route::delete('empleados/{employee}', [PreNominaController::class, 'destroyEmpleado'])->name('empleados.destroy');
            Route::get('empleados/plantilla-csv', [PreNominaController::class, 'descargarPlantillaCsv'])->name('empleados.csv-template');
            Route::post('empleados/importar-csv/preview', [PreNominaController::class, 'previewEmpleadosCsv'])->name('empleados.csv-preview');
            Route::post('empleados/importar-csv/confirmar', [PreNominaController::class, 'confirmarEmpleadosCsv'])->name('empleados.csv-confirm');

            Route::prefix('catalogos')->name('catalogos.')->group(function () {
                Route::get('areas', [CatalogosController::class, 'areas'])->name('areas');
                Route::get('puestos', [CatalogosController::class, 'puestos'])->name('puestos');
                Route::get('frecuencias', [CatalogosController::class, 'frecuencias'])->name('frecuencias');
                Route::get('conceptos', [CatalogosController::class, 'conceptos'])->name('conceptos');
                Route::get('nacionalidades', [CatalogosController::class, 'nacionalidades'])->name('nacionalidades');
                Route::get('tipos-negocio', [CatalogosController::class, 'tiposNegocio'])->name('tipos-negocio');
                Route::post('{catalog}', [CatalogosController::class, 'store'])->name('store');
                Route::put('{catalog}/{id}', [CatalogosController::class, 'update'])->name('update');
                Route::delete('{catalog}/{id}', [CatalogosController::class, 'destroy'])->name('destroy');
            });

            Route::get('asistencias', [PreNominaController::class, 'asistencias'])->name('asistencias');
            Route::get('asistencias/{attendance}', [PreNominaController::class, 'attendanceDetail'])->name('asistencias.show');
            Route::put('asistencias/{attendance}', [PreNominaController::class, 'updateAttendance'])->name('asistencias.update');
            Route::put('empleados/{employee}/horarios/{workSchedule}', [PreNominaController::class, 'updateSchedule'])->name('horarios.update');

            // Endpoints Funcionales que persisten en la BD
            Route::post('ajustar', [PreNominaController::class, 'guardarAjuste'])->name('ajustar');
            Route::post('recalcular', [PreNominaController::class, 'recalcular'])->name('recalcular');
            Route::post('crear-periodo', [PreNominaController::class, 'crearPeriodo'])->name('crear-periodo');
            Route::delete('periodos/{period}', [PreNominaController::class, 'eliminarPeriodo'])->whereNumber('period')->name('periodos.destroy');
            Route::post('cambiar-estado', [PreNominaController::class, 'cambiarEstado'])->name('cambiar-estado');
            Route::post('aprobar-masivo', [PreNominaController::class, 'aprobarMasivo'])->name('aprobar-masivo');
        });
    });
});

require __DIR__.'/settings.php';
