<?php

use App\Models\AiPendingAction;
use App\Models\AiReport;
use App\Models\User;
use App\Services\Ai\Actions\PendingActionService;
use App\Services\Ai\Payroll\PreNominaService;
use App\Services\Ai\Tools\InvalidToolCallException;
use App\Services\Ai\Tools\PlatformUpdates;
use App\Services\Ai\Tools\ToolboxFactory;
use App\Services\Ai\Tools\ToolOutcome;
use Database\Seeders\NexusAiDemoSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
 * Estas pruebas usan information_schema (MySQL/MariaDB). En SQLite se omiten.
 */
$requiresMysql = fn (): bool => ! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

beforeEach(function () {
    Cache::flush();
    Storage::fake('local');
});

function auroraCompanyId(): int
{
    return (int) DB::table('companies')->where('name', 'Distribuidora Aurora (Demo)')->value('id');
}

function runTool(int $company, string $name, array $args = []): ToolOutcome
{
    return app(ToolboxFactory::class)->make($company, null, 'Tester')->execute($name, $args);
}

/** @return array<string, int|string> */
function keyed(ToolOutcome $outcome): array
{
    return collect($outcome->response['filas'])->mapWithKeys(fn (array $row): array => [$row[0] => $row[1]])->sortKeys()->all();
}

test('cuenta y agrupa con nombres legibles, no con ids', function () {
    $this->seed(NexusAiDemoSeeder::class);

    $outcome = runTool(1, 'consultar_datos', [
        'tabla' => 'leads',
        'agrupar_por' => [['columna' => 'lead_stage_id']],
        'agregaciones' => [['funcion' => 'count', 'columna' => '*', 'alias' => 'total']],
    ]);

    expect($outcome->response)->not->toHaveKey('error')
        ->and($outcome->response['columnas'])->toBe(['lead_stage_id', 'total'])
        ->and(array_map('intval', keyed($outcome)))->toBe(['Cerrado' => 1, 'Contactado' => 2, 'Negociación' => 1, 'Nuevo' => 2]);
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('cada consulta se limita a la empresa: es imposible leer datos de otra', function () {
    $this->seed(NexusAiDemoSeeder::class);
    $aurora = auroraCompanyId();
    $args = ['tabla' => 'leads', 'columnas' => ['full_name'], 'limite' => 200];

    $nexus = collect(runTool(1, 'consultar_datos', $args)->response['filas'])->flatten();
    $other = collect(runTool($aurora, 'consultar_datos', $args)->response['filas'])->flatten();

    expect($nexus)->toHaveCount(6)->and($nexus)->toContain('Carlos Beltrán')->and($nexus)->not->toContain('Roberto Quiroz');
    expect($other)->toHaveCount(5)->and($other)->toContain('Roberto Quiroz')->and($other)->not->toContain('Carlos Beltrán');

    // Un parámetro de empresa que invente el modelo se ignora: no existe tal opción.
    $injected = runTool(1, 'consultar_datos', $args + ['company_id' => $aurora, 'empresa' => $aurora]);
    expect(collect($injected->response['filas'])->flatten())->not->toContain('Roberto Quiroz');
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('las columnas sensibles no se pueden consultar ni aparecen por omisión', function () {
    $this->seed(NexusAiDemoSeeder::class);

    foreach ([['users', 'passwd'], ['employees', 'curp'], ['employees', 'ssn']] as [$table, $column]) {
        $outcome = runTool(1, 'consultar_datos', ['tabla' => $table, 'columnas' => [$column]]);

        expect($outcome->response)->toHaveKey('error')
            ->and($outcome->response['error'])->not->toContain('passwd, ')
            ->and($outcome->response)->not->toHaveKey('filas');
    }

    $listing = runTool(1, 'consultar_datos', ['tabla' => 'users']);
    expect($listing->response['columnas'])->not->toContain('passwd')
        ->and(json_encode($listing->response))->not->toContain('$2y$');
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('una consulta inválida devuelve un error claro al modelo para que la corrija', function () {
    $this->seed(NexusAiDemoSeeder::class);

    expect(runTool(1, 'consultar_datos', ['tabla' => 'no_existe'])->response['error'])->toContain('Tablas disponibles');
    expect(runTool(1, 'consultar_datos', ['tabla' => 'leads', 'columnas' => ['inventada']])->response['error'])->toContain('Columnas disponibles');
    expect(runTool(1, 'consultar_datos', ['tabla' => 'leads', 'filtros' => [['columna' => 'priority', 'operador' => 'DROP']]])->response['error'])->toContain('Operador');
    expect(runTool(1, 'consultar_datos', ['tabla' => 'leads', 'agregaciones' => [['funcion' => 'sum', 'columna' => 'priority']]])->response['error'])->toContain('numéricas');
    expect(runTool(1, 'consultar_datos', ['tabla' => 'leads', 'filtros' => [['columna' => 'priority', 'operador' => '=']]])->response['error'])->toContain('value');
    expect(runTool(1, 'herramienta_falsa')->response['error'])->toContain('desconocida');
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('los valores con comillas o SQL se tratan como texto y no rompen la consulta', function () {
    $this->seed(NexusAiDemoSeeder::class);

    $outcome = runTool(1, 'consultar_datos', [
        'tabla' => 'leads',
        'filtros' => [['columna' => 'full_name', 'operador' => 'contiene', 'valor' => "x'; DROP TABLE leads; --"]],
        'agregaciones' => [['funcion' => 'count', 'columna' => '*']],
    ]);

    expect($outcome->response['filas'])->toBe([[0]])->and(DB::table('leads')->count())->toBeGreaterThan(0);
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('filtra por el nombre de la persona sin conocer su id y agrupa por mes', function () {
    $this->seed(NexusAiDemoSeeder::class);

    $ana = runTool(1, 'consultar_datos', [
        'tabla' => 'attendances',
        'filtros' => [['columna' => 'employee_id', 'operador' => 'etiqueta_contiene', 'valor' => 'Ana']],
        'agregaciones' => [['funcion' => 'count', 'columna' => '*']],
    ]);
    expect($ana->response['filas'])->toBe([[10]]);

    $nadie = runTool(1, 'consultar_datos', [
        'tabla' => 'attendances',
        'filtros' => [['columna' => 'employee_id', 'operador' => 'etiqueta_contiene', 'valor' => 'Inexistente']],
        'agregaciones' => [['funcion' => 'count', 'columna' => '*']],
    ]);
    expect($nadie->response['filas'])->toBe([[0]]);

    $byMonth = runTool(1, 'consultar_datos', [
        'tabla' => 'attendances',
        'agrupar_por' => [['columna' => 'attendance_date', 'periodo' => 'month']],
        'agregaciones' => [['funcion' => 'count', 'columna' => '*', 'alias' => 'registros']],
    ]);
    expect($byMonth->response['columnas'])->toBe(['attendance_date_month', 'registros']);
    foreach ($byMonth->response['filas'] as $row) {
        expect($row[0])->toMatch('/^\d{4}-\d{2}$/');
    }
    expect(array_sum(array_column($byMonth->response['filas'], 1)))->toBe(30);
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('los totales y promedios de una columna numérica los calcula la base de datos', function () {
    $this->seed(NexusAiDemoSeeder::class);

    $outcome = runTool(1, 'consultar_datos', [
        'tabla' => 'attendances',
        'agregaciones' => [
            ['funcion' => 'sum', 'columna' => 'late_minutes', 'alias' => 'minutos'],
            ['funcion' => 'max', 'columna' => 'late_minutes', 'alias' => 'maximo'],
        ],
    ]);

    $expected = (int) DB::table('attendances as a')->join('employees as e', 'e.id', '=', 'a.employee_id')->join('users as u', 'u.id', '=', 'e.id_user')
        ->where('u.company_id', 1)->sum('a.late_minutes');

    expect((int) $outcome->response['filas'][0][0])->toBe($expected)
        ->and((int) $outcome->response['filas'][0][1])->toBe(17);
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('el límite se respeta y avisa si hay más filas', function () {
    $this->seed(NexusAiDemoSeeder::class);

    $outcome = runTool(1, 'consultar_datos', ['tabla' => 'attendances', 'limite' => 5]);

    expect($outcome->response['filas'])->toHaveCount(5)->and($outcome->response['truncado'])->toBeTrue();
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('genera un reporte PDF con datos reales y lo deja listo para descargar', function () {
    $this->seed(NexusAiDemoSeeder::class);

    $outcome = runTool(1, 'generar_reporte_pdf', [
        'titulo' => 'Leads por etapa',
        'subtitulo' => 'Noviembre de 2026',
        'secciones' => [
            ['titulo' => 'Por etapa', 'descripcion' => 'Cuántos leads hay en cada etapa.', 'consulta' => [
                'tabla' => 'leads',
                'agrupar_por' => [['columna' => 'lead_stage_id']],
                'agregaciones' => [['funcion' => 'count', 'columna' => '*', 'alias' => 'total']],
            ]],
            ['titulo' => 'Prioridad alta', 'consulta' => [
                'tabla' => 'leads', 'columnas' => ['full_name', 'email'],
                'filtros' => [['columna' => 'priority', 'operador' => '=', 'valor' => 'alta']],
            ]],
        ],
    ]);

    expect($outcome->response)->not->toHaveKey('error')
        ->and($outcome->response['reporte_listo'])->toBeTrue()
        ->and($outcome->artifacts)->toHaveCount(1)
        ->and($outcome->artifacts[0]['url'])->toContain('/ia/reportes/');

    $report = AiReport::query()->findOrFail($outcome->artifacts[0]['id']);
    $pdf = Storage::disk('local')->get($report->path);

    expect($report->company_id)->toBe(1)
        ->and($report->meta['sections'])->toBe(2)
        ->and($report->meta['rows'])->toBe(4 + 3)
        ->and(str_starts_with((string) $pdf, '%PDF'))->toBeTrue()
        ->and(strlen((string) $pdf))->toBeGreaterThan(2000);
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('un reporte con una consulta inválida no se genera y se le explica al modelo', function () {
    $this->seed(NexusAiDemoSeeder::class);

    $outcome = runTool(1, 'generar_reporte_pdf', [
        'titulo' => 'Roto',
        'secciones' => [['titulo' => 'Mala', 'consulta' => ['tabla' => 'no_existe']]],
    ]);

    expect($outcome->response)->toHaveKey('error')->and($outcome->artifacts)->toBe([]);
    expect(AiReport::query()->count())->toBe(0);
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('la pre-nómina se calcula con las asistencias y descuenta las faltas justificadas', function () {
    $this->seed(NexusAiDemoSeeder::class);
    $from = now()->subDays(20)->toDateString();
    $to = now()->toDateString();

    $service = app(PreNominaService::class);
    $preview = $service->preview(1, $from, $to, 'quincenal');

    expect($preview['rows'])->toHaveCount(3)->and($preview['totals']['empleados'])->toBe(3);
    $first = $preview['rows'][0];
    $expected = DB::table('attendances')->where('employee_id', $first['employee_id'])->whereBetween('attendance_date', [$from, $to])
        ->selectRaw("sum(status in ('presente','retardo')) w, sum(status='retardo') l, sum(status='falta') f")->first();
    expect($first['dias_trabajados'])->toBe((int) $expected->w)
        ->and($first['retardos'])->toBe((int) $expected->l)
        ->and($first['faltas'])->toBe((int) $expected->f);

    // Una incidencia justificada que cubre una falta deja de contarla.
    $absence = DB::table('attendances')->where('employee_id', $first['employee_id'])->where('status', 'falta')->first();
    if ($absence !== null) {
        DB::table('incidents')->insert([
            'employee_id' => $first['employee_id'], 'incident_type_id' => (int) DB::table('incident_types')->value('id'),
            'start_date' => $absence->attendance_date, 'end_date' => $absence->attendance_date, 'status' => 'justificada',
        ]);
        $after = $service->preview(1, $from, $to, 'quincenal')['rows'][0];
        expect($after['faltas'])->toBe($first['faltas'] - 1)->and($after['faltas_justificadas'])->toBe(1);
    }
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('la pre-nómina valida fechas, periodo y frecuencia con mensajes claros', function () {
    $this->seed(NexusAiDemoSeeder::class);
    $service = app(PreNominaService::class);

    expect(fn () => $service->preview(1, '15/11/2026', '2026-11-30'))->toThrow(InvalidToolCallException::class, 'AAAA-MM-DD');
    expect(fn () => $service->preview(1, '2026-11-30', '2026-11-01'))->toThrow(InvalidToolCallException::class, 'anterior');
    expect(fn () => $service->preview(1, '2026-01-01', '2026-12-31'))->toThrow(InvalidToolCallException::class, 'más de 31 días');
    expect(fn () => $service->preview(1, '2026-11-01', '2026-11-15', 'bimestral'))->toThrow(InvalidToolCallException::class, 'Opciones');
    expect(fn () => $service->preview(1, '2026-11-01', '2026-11-15', 'mensual'))->toThrow(InvalidToolCallException::class, 'No hay empleados');
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('preparar la pre-nómina NO guarda nada: solo deja una acción pendiente de confirmar', function () {
    $this->seed(NexusAiDemoSeeder::class);

    $outcome = runTool(1, 'preparar_prenomina', ['inicio' => now()->subDays(14)->toDateString(), 'fin' => now()->toDateString(), 'frecuencia' => 'quincenal']);

    expect($outcome->response['accion_pendiente'])->toBeTrue()
        ->and($outcome->response['vista_previa']['totales']['empleados'])->toBe(3)
        ->and($outcome->actions)->toHaveCount(1)
        ->and($outcome->actions[0]['confirmLabel'])->toBe('Generar pre-nómina');

    expect(DB::table('payroll_periods')->count())->toBe(0)->and(DB::table('payrolls')->count())->toBe(0);
    expect(AiPendingAction::query()->where('status', 'pending')->count())->toBe(1);
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('al confirmar se genera la pre-nómina y su PDF una sola vez; regenerar actualiza sin duplicar', function () {
    $this->seed(NexusAiDemoSeeder::class);
    $args = ['inicio' => now()->subDays(14)->toDateString(), 'fin' => now()->toDateString(), 'frecuencia' => 'quincenal'];
    $service = app(PendingActionService::class);

    $first = AiPendingAction::query()->findOrFail(runTool(1, 'preparar_prenomina', $args)->actions[0]['id']);
    $result = $service->confirm($first, 'Tester');

    expect($result['message'])->toContain('quedó generada')
        ->and($result['report'])->toBeInstanceOf(AiReport::class)
        ->and(DB::table('payroll_periods')->count())->toBe(1)
        ->and(DB::table('payrolls')->count())->toBe(3);
    expect(DB::table('payrolls')->pluck('net_amount')->unique()->all())->toBe(['0.00']);
    expect(str_starts_with((string) Storage::disk('local')->get($result['report']->path), '%PDF'))->toBeTrue();

    // Una segunda confirmación de la misma acción no hace nada.
    expect(fn () => $service->confirm($first->fresh(), 'Tester'))->toThrow(InvalidToolCallException::class, 'ya fue atendida');
    expect(DB::table('payrolls')->count())->toBe(3);

    // Pedir lo mismo otra vez actualiza el periodo, no lo duplica.
    $second = AiPendingAction::query()->findOrFail(runTool(1, 'preparar_prenomina', $args)->actions[0]['id']);
    expect($service->confirm($second, 'Tester')['message'])->toContain('se actualizó');
    expect(DB::table('payroll_periods')->count())->toBe(1)->and(DB::table('payrolls')->count())->toBe(3);

    // Un periodo exportado ya no se puede tocar.
    DB::table('payroll_periods')->update(['status' => 'exportado']);
    $third = AiPendingAction::query()->findOrFail(runTool(1, 'preparar_prenomina', $args)->actions[0]['id']);
    expect(fn () => $service->confirm($third, 'Tester'))->toThrow(InvalidToolCallException::class, 'exportado');
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('una acción vencida no se ejecuta', function () {
    $this->seed(NexusAiDemoSeeder::class);
    $action = AiPendingAction::query()->findOrFail(runTool(1, 'preparar_prenomina', [
        'inicio' => now()->subDays(14)->toDateString(), 'fin' => now()->toDateString(), 'frecuencia' => 'quincenal',
    ])->actions[0]['id']);
    $action->forceFill(['expires_at' => now()->subMinute()])->save();

    expect(fn () => app(PendingActionService::class)->confirm($action->fresh(), 'Tester'))->toThrow(InvalidToolCallException::class, 'expiró');
    expect(DB::table('payrolls')->count())->toBe(0);
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('las novedades de la plataforma y las aclaraciones funcionan como herramientas', function () {
    $updates = runTool(1, 'novedades_plataforma', ['limite' => 5]);
    expect($updates->response)->toHaveKey('novedades');
    foreach ($updates->response['novedades'] as $item) {
        expect($item)->toHaveKeys(['fecha', 'tipo', 'cambio']);
    }

    expect(runTool(1, 'pedir_aclaracion', ['pregunta' => '¿De qué periodo?'])->final)->toBe('¿De qué periodo?');
    expect(runTool(1, 'sin_datos')->final)->toContain('No cuento con esa información');
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('un documento de novedades usa las novedades reales y no consulta datos de la empresa', function () {
    $this->mock(PlatformUpdates::class)->shouldReceive('latest')->andReturn([
        ['fecha' => '2026-11-29', 'tipo' => 'Nueva función', 'cambio' => 'pedir el RFC de la empresa al iniciar sesión'],
        ['fecha' => '2026-11-28', 'tipo' => 'Corrección', 'cambio' => 'corregir vistas de recuperación'],
    ]);

    $outcome = runTool(1, 'generar_reporte_pdf', [
        'titulo' => 'Novedades de NexusERP',
        'introduccion' => 'Resumen de las últimas actualizaciones de la plataforma.',
        'secciones' => [
            ['titulo' => 'Últimas actualizaciones', 'tipo' => 'novedades'],
            ['titulo' => 'Qué significa para ti', 'tipo' => 'texto', 'puntos' => ['**Más seguridad** al iniciar sesión.', 'Recuperar tu contraseña es más claro.']],
        ],
        'conclusion' => 'Las mejoras ya están disponibles.',
    ]);

    expect($outcome->response)->not->toHaveKey('error')
        ->and($outcome->response['secciones'])->toBe([
            ['titulo' => 'Últimas actualizaciones', 'tipo' => 'novedades', 'filas' => 2],
            ['titulo' => 'Qué significa para ti', 'tipo' => 'texto'],
        ]);

    $report = AiReport::query()->findOrFail($outcome->artifacts[0]['id']);
    expect($report->meta['kind'])->toBe('documento')
        ->and(str_starts_with((string) Storage::disk('local')->get($report->path), '%PDF'))->toBeTrue();
});

test('el documento renderiza textos e introducción sin inventar un resumen de registros', function () {
    $html = view('pdf.report', [
        'title' => 'Guía', 'subtitle' => null, 'summary' => 'Introducción escrita.', 'conclusion' => 'Cierre.',
        'kindLabel' => 'Documento', 'hasData' => false, 'company' => 'Acme', 'author' => 'Ana', 'generatedAt' => '29/11/2026 10:00',
        'sections' => [['kind' => 'text', 'heading' => 'Paso uno', 'description' => null, 'paragraphs' => ['Primer párrafo.'], 'bullets' => ['Un punto'], 'columns' => [], 'rows' => [], 'numeric' => [], 'note' => null, 'chart' => null]],
    ])->render();

    expect($html)->toContain('Documento', 'Introducción escrita.', 'Primer párrafo.', '<li>Un punto</li>', 'Conclusiones', 'Cierre.')
        ->not->toContain('No hay registros', 'registro(s)', 'Las tablas y gráficas se calcularon');
});

test('las secciones mal formadas o las gráficas sin sentido se rechazan con un mensaje para corregir', function (array $section, string $message) {
    $this->seed(NexusAiDemoSeeder::class);

    $outcome = runTool(1, 'generar_reporte_pdf', ['titulo' => 'Prueba', 'secciones' => [$section]]);

    expect($outcome->response['error'] ?? '')->toContain($message)
        ->and(AiReport::query()->count())->toBe(0);
})->with([
    'texto sin contenido' => [['titulo' => 'A', 'tipo' => 'texto'], 'parrafos'],
    'datos sin consulta' => [['titulo' => 'A', 'tipo' => 'datos'], 'consulta'],
    'tipo desconocido' => [['titulo' => 'A', 'tipo' => 'magia'], 'tipo'],
    'gráfica en texto' => [['titulo' => 'A', 'tipo' => 'texto', 'parrafos' => ['x'], 'grafica' => ['tipo' => 'barras', 'columna_etiqueta' => 0, 'columna_valor' => 1]], 'solo van en secciones de datos'],
    'gráfica de un solo valor' => [['titulo' => 'A', 'consulta' => ['tabla' => 'leads', 'agregaciones' => [['funcion' => 'count', 'columna' => '*', 'alias' => 'total']]], 'grafica' => ['tipo' => 'barras', 'columna_etiqueta' => 0, 'columna_valor' => 0]], 'distintas'],
    'gráfica de identificadores' => [['titulo' => 'A', 'consulta' => ['tabla' => 'leads', 'columnas' => ['full_name', 'lead_stage_id']], 'grafica' => ['tipo' => 'barras', 'columna_etiqueta' => 0, 'columna_valor' => 1]], 'identificadores'],
])->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('una gráfica con una sola categoría se rechaza', function () {
    $this->seed(NexusAiDemoSeeder::class);

    $outcome = runTool(1, 'generar_reporte_pdf', ['titulo' => 'Prueba', 'secciones' => [[
        'titulo' => 'Total', 'consulta' => [
            'tabla' => 'leads', 'filtros' => [['columna' => 'priority', 'operador' => '=', 'valor' => 'alta']],
            'agrupar_por' => [['columna' => 'priority']], 'agregaciones' => [['funcion' => 'count', 'columna' => '*', 'alias' => 'total']],
        ],
        'grafica' => ['tipo' => 'barras', 'columna_etiqueta' => 0, 'columna_valor' => 1],
    ]]]);

    expect($outcome->response['error'] ?? '')->toContain('un solo valor');
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('los catálogos compartidos se consultan y son iguales para todas las empresas', function () {
    $this->seed(NexusAiDemoSeeder::class);
    $count = ['agregaciones' => [['funcion' => 'count', 'columna' => '*', 'alias' => 'total']]];

    foreach (['nationalities', 'business_types', 'payroll_frequencies', 'lead_stages'] as $catalog) {
        $nexus = runTool(1, 'consultar_datos', ['tabla' => $catalog] + $count)->response;
        $aurora = runTool(auroraCompanyId(), 'consultar_datos', ['tabla' => $catalog] + $count)->response;

        expect($nexus)->not->toHaveKey('error')
            ->and((int) $nexus['filas'][0][0])->toBeGreaterThan(0)
            ->and($aurora['filas'])->toBe($nexus['filas']);
    }

    $listing = runTool(1, 'consultar_datos', ['tabla' => 'business_types', 'limite' => 5])->response;
    expect($listing)->not->toHaveKey('error')->and($listing['filas'])->not->toBeEmpty();

    $schema = app(ToolboxFactory::class)->make(1, null, 'Tester')->schemaDescription();
    expect($schema)->toContain('- nationalities [catálogo compartido')
        ->and($schema)->not->toContain('- auth_users');
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('las tablas internas siguen fuera del alcance del asistente', function () {
    $this->seed(NexusAiDemoSeeder::class);

    foreach (['auth_users', 'sessions', 'whatsapp_links', 'ai_reports'] as $table) {
        expect(runTool(1, 'consultar_datos', ['tabla' => $table])->response['error'] ?? '')->toContain('no está disponible');
    }
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('Nexus reconoce solo los catálogos propios de la empresa por su forma', function () {
    $this->seed(NexusAiDemoSeeder::class);

    $schema = app(ToolboxFactory::class)->make(1, null, 'Tester')->schemaDescription();

    expect($schema)->toContain('- areas [catálogo de la empresa]', '- positions [catálogo de la empresa]', '- payroll_concepts [catálogo de la empresa]')
        ->and($schema)->not->toContain('- users [catálogo', '- companies [catálogo', '- employees [catálogo', '- leads [catálogo');
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('un listado sin columnas pedidas omite las de control y la de empresa', function () {
    $this->seed(NexusAiDemoSeeder::class);

    $columns = runTool(1, 'consultar_datos', ['tabla' => 'areas'])->response['columnas'];

    expect($columns)->toContain('code', 'name')
        ->not->toContain('company_id', 'created_at', 'updated_at', 'created_user_id');
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('una sección de catálogo en un documento trae todas sus filas', function () {
    $this->seed(NexusAiDemoSeeder::class);
    $total = DB::table('nationalities')->count();

    $outcome = runTool(1, 'generar_reporte_pdf', ['titulo' => 'Catálogos', 'secciones' => [
        ['titulo' => 'Nacionalidades', 'consulta' => ['tabla' => 'nationalities', 'columnas' => ['nationality', 'country']]],
        ['titulo' => 'Áreas', 'consulta' => ['tabla' => 'areas', 'columnas' => ['company_id', 'code', 'name']], 'encabezados' => ['Empresa', 'Código', 'Nombre']],
    ]]);

    expect($outcome->response)->not->toHaveKey('error')
        ->and($outcome->response['secciones'][0]['filas'])->toBe(min($total, 200));
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('las fechas con hora se leen, filtran y agrupan en la hora local de la empresa', function () {
    $this->seed(NexusAiDemoSeeder::class);
    config(['nexus_ai.report_timezone' => 'America/Mexico_City']);
    $user = User::factory()->create(['company_id' => 1]);
    DB::table('time_checks')->insert([
        'company_id' => 1, 'user_id' => $user->id, 'is_entry' => 1, 'checked_at' => '2026-11-30 05:24:44',
        'latitude' => 25.5, 'longitude' => -103.4, 'within_margin' => 1,
    ]);

    $list = runTool(1, 'consultar_datos', ['tabla' => 'time_checks', 'columnas' => ['checked_at']])->response;
    expect($list['filas'])->toBe([['2026-11-29 23:24:44']]);

    $count = ['agregaciones' => [['funcion' => 'count', 'columna' => '*', 'alias' => 'total']]];
    $sameDay = runTool(1, 'consultar_datos', ['tabla' => 'time_checks', 'filtros' => [['columna' => 'checked_at', 'operador' => '=', 'valor' => '2026-11-29']]] + $count)->response;
    $nextDay = runTool(1, 'consultar_datos', ['tabla' => 'time_checks', 'filtros' => [['columna' => 'checked_at', 'operador' => '=', 'valor' => '2026-11-30']]] + $count)->response;
    expect((int) $sameDay['filas'][0][0])->toBe(1)->and((int) $nextDay['filas'][0][0])->toBe(0);

    $grouped = runTool(1, 'consultar_datos', ['tabla' => 'time_checks', 'agrupar_por' => [['columna' => 'checked_at', 'periodo' => 'day']]] + $count)->response;
    expect($grouped['filas'][0][0])->toBe('2026-11-29');
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('se busca a una persona por su nombre en cualquier tabla y las duraciones llegan convertidas', function (array $filter, array $expected) {
    $this->seed(NexusAiDemoSeeder::class);
    $employee = DB::table('employees as e')->join('users as u', 'u.id', '=', 'e.id_user')->where('u.nickname', 'sofia.ramirez')->value('e.id');
    DB::table('attendances')->update(['worked_seconds' => 0]);
    foreach ([92, 3, 4806] as $seconds) {
        DB::table('attendances')->insert(['employee_id' => $employee, 'attendance_date' => '2026-11-30', 'check_in' => '09:00:00', 'worked_seconds' => $seconds, 'status' => 'on_time']);
    }

    $response = runTool(1, 'consultar_datos', ['tabla' => 'attendances', 'filtros' => [$filter],
        'agregaciones' => [['funcion' => 'sum', 'columna' => 'worked_seconds', 'alias' => 'trabajado']]])->response;

    expect($response['filas'])->toBe($expected);
})->with([
    'nombre completo sin acentos' => [['columna' => 'employee_id', 'operador' => 'etiqueta_contiene', 'valor' => 'sofia ramirez'], [['1 h 21 min 41 s']]],
    'apellido primero' => [['columna' => 'employee_id', 'operador' => 'etiqueta_contiene', 'valor' => 'RAMÍREZ Sofía'], [['1 h 21 min 41 s']]],
    'con igual' => [['columna' => 'employee_id', 'operador' => '=', 'valor' => 'Sofia Ramirez'], [['1 h 21 min 41 s']]],
    'con contiene' => [['columna' => 'employee_id', 'operador' => 'contiene', 'valor' => 'sofía'], [['1 h 21 min 41 s']]],
    'con lista' => [['columna' => 'employee_id', 'operador' => 'in', 'valores' => ['Sofía Ramírez']], [['1 h 21 min 41 s']]],
])->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('por nombre tampoco se puede llegar a los datos de otra empresa', function () {
    $this->seed(NexusAiDemoSeeder::class);

    $response = runTool(auroraCompanyId(), 'consultar_datos', ['tabla' => 'attendances', 'filtros' => [['columna' => 'employee_id', 'operador' => '=', 'valor' => 'Sofía Ramírez']]])->response;

    expect($response['filas'])->toBe([])->and($response['nota'])->toContain('No adivines ids');
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');

test('los estados de asistencia se muestran y se filtran en español', function () {
    $this->seed(NexusAiDemoSeeder::class);
    DB::table('attendances')->where('employee_id', DB::table('employees')->value('id'))->update(['status' => 'out_of_shift']);
    $count = DB::table('attendances as a')->join('employees as e', 'e.id', '=', 'a.employee_id')->join('users as u', 'u.id', '=', 'e.id_user')
        ->where('u.company_id', 1)->where('a.status', 'out_of_shift')->count();

    foreach ([['operador' => '=', 'valor' => 'fuera de horario'], ['operador' => 'in', 'valores' => ['Fuera de horario', 'Retardo']], ['operador' => '=', 'valor' => 'out_of_shift']] as $filter) {
        $rows = runTool(1, 'consultar_datos', ['tabla' => 'attendances', 'columnas' => ['status'], 'filtros' => [['columna' => 'status'] + $filter], 'limite' => 200])->response['filas'];
        expect($count)->toBeGreaterThan(0)->and($rows)->toHaveCount($count)->and($rows[0])->toBe(['Fuera de horario']);
    }
})->skip($requiresMysql, 'Requiere MySQL/MariaDB.');
