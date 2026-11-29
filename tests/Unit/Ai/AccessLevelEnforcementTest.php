<?php

use App\Services\Ai\AccessLevel;
use App\Services\Ai\NexusAssistant;
use App\Services\Ai\Retriever;
use App\Services\Ai\Tools\ToolboxFactory;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

/**
 * Los permisos se aplican en la petición que recibe el modelo: qué herramientas se le
 * ofrecen, qué contexto de la empresa ve y con qué instrucciones trabaja.
 */
beforeEach(function () {
    config()->set('nexus_ai.driver', 'gemini');
    config()->set('nexus_ai.gemini.keys', ['llave-de-prueba']);
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response([
        'candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => 'Respuesta de prueba.']]]]],
    ])]);
});

/**
 * @return array{tools: list<string>, system: string, prompt: string}
 */
function sentToModel(): array
{
    $request = Http::recorded()->first()[0];
    expect($request)->toBeInstanceOf(Request::class);
    $data = $request->data();

    return [
        'tools' => array_column($data['tools'][0]['functionDeclarations'] ?? [], 'name'),
        'system' => (string) ($data['systemInstruction']['parts'][0]['text'] ?? ''),
        'prompt' => (string) ($data['contents'][0]['parts'][0]['text'] ?? ''),
    ];
}

test('a un invitado no se le ofrecen herramientas de datos ni se busca contexto de la empresa', function () {
    $retriever = Mockery::mock(Retriever::class);
    $retriever->shouldNotReceive('retrieve');
    app()->instance(Retriever::class, $retriever);

    $result = app(NexusAssistant::class)->ask(
        1,
        '¿Cuánto gana cada empleado?',
        [],
        [],
        1,
        'Dueño',
        AccessLevel::Guest,
        'Estás en el grupo de WhatsApp «Ventas». Te escribe Luis, que NO es el dueño de la cuenta.',
    );

    $sent = sentToModel();

    expect($sent['tools'])->toBe(['novedades_plataforma', 'pedir_aclaracion'])
        ->and($sent['system'])->toContain('NO tiene acceso a los datos internos de la empresa')
        ->and($sent['system'])->toContain('«Ventas»')
        ->and($sent['system'])->not->toContain('TABLAS DISPONIBLES')
        // Una respuesta general a un invitado no se reemplaza por «sin datos».
        ->and($result->answer)->toBe('Respuesta de prueba.');
});

test('un chat autorizado consulta datos y reportes, pero no puede preparar la pre-nómina', function () {
    $retriever = Mockery::mock(Retriever::class);
    $retriever->shouldReceive('retrieve')->once()->andReturn([]);
    app()->instance(Retriever::class, $retriever);

    app(NexusAssistant::class)->ask(1, '¿Cuántos leads hay?', [], [], 1, 'Dueño', AccessLevel::Trusted, 'Te escribe Ana.');

    $sent = sentToModel();

    expect($sent['tools'])->toContain('consultar_datos', 'generar_reporte_pdf')
        ->and($sent['tools'])->not->toContain('preparar_prenomina')
        ->and($sent['system'])->toContain('autorizado por el dueño')
        ->and($sent['system'])->toContain('Te escribe Ana.');
});

test('el dueño conserva todas las herramientas, igual que en la web', function () {
    $retriever = Mockery::mock(Retriever::class);
    $retriever->shouldReceive('retrieve')->once()->andReturn([]);
    app()->instance(Retriever::class, $retriever);

    app(NexusAssistant::class)->ask(1, '¿Cuántos leads hay?', [], [], 1, 'Dueño');

    expect(sentToModel()['tools'])->toBe([
        'consultar_datos', 'generar_reporte_pdf', 'novedades_plataforma', 'preparar_prenomina', 'pedir_aclaracion', 'sin_datos',
    ]);
});

test('aunque el modelo pida una herramienta que no se le ofreció, no se ejecuta', function () {
    $toolbox = app(ToolboxFactory::class)->make(1, 1, 'Dueño', AccessLevel::Guest);

    $outcome = $toolbox->execute('consultar_datos', ['tabla' => 'employees']);

    expect($outcome->response)->toHaveKey('error')
        ->and($outcome->response['error'])->toContain('No tienes permiso')
        ->and($toolbox->schemaDescription())->toBe('');
});

test('una herramienta sin argumentos se reenvía a Gemini con «args» como objeto, no como lista', function () {
    $retriever = Mockery::mock(Retriever::class);
    $retriever->shouldReceive('retrieve')->andReturn([]);
    app()->instance(Retriever::class, $retriever);

    // Cliente HTTP limpio: el falso general del beforeEach respondería primero.
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['*' => Http::sequence()
        ->push(['candidates' => [['content' => ['role' => 'model', 'parts' => [['functionCall' => ['name' => 'novedades_plataforma', 'args' => new stdClass]]]]]]])
        ->push(['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => 'Hay novedades.']]]]]]),
    ]);

    $result = app(NexusAssistant::class)->ask(1, '¿Qué hay de nuevo?', [], [], 1, 'Dueño');

    $second = Http::recorded()[1][0]->body();

    expect($result->answer)->toBe('Hay novedades.')
        ->and($second)->toContain('"functionCall":{"name":"novedades_plataforma","args":{}}')
        ->and($second)->not->toContain('"args":[]');
});
