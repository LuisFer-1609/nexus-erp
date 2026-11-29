<?php

use App\Services\WhatsApp\WhatsappFormatter;

test('convierte negritas, encabezados y viñetas de Markdown al formato de WhatsApp', function () {
    $text = (new WhatsappFormatter)->format("## Resumen de **leads**\n\nTienes **12 leads**:\n- 5 en *Nuevo*\n* 7 en __Contactado__");

    expect($text)->toBe("*Resumen de leads*\n\nTienes *12 leads*:\n• 5 en *Nuevo*\n• 7 en *Contactado*");
});

test('las tablas se convierten en filas legibles y se quitan los separadores', function () {
    $text = (new WhatsappFormatter)->format("| Empleado | Retardo |\n|---|:---:|\n| Ana | 17 min |");

    expect($text)->toBe("Empleado · Retardo\nAna · 17 min");
});

test('los enlaces muestran el texto y la dirección, y no quedan líneas en blanco de más', function () {
    $text = (new WhatsappFormatter)->format("Abre [Nexus](https://nexus.test/crm)\n\n\n\nListo");

    expect($text)->toBe("Abre Nexus (https://nexus.test/crm)\n\nListo");
});

test('los mensajes demasiado largos se recortan con puntos suspensivos', function () {
    $text = (new WhatsappFormatter)->format(str_repeat('a', 5000));

    expect(mb_strlen($text))->toBe(WhatsappFormatter::MAX_LENGTH)
        ->and($text)->toEndWith('…');
});
