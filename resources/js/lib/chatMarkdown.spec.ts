import { describe, expect, it } from 'vitest';

import { renderChatMarkdown } from './chatMarkdown';

/**
 * Pruebas unitarias de seguridad (XSS) para el renderizador de Markdown del chat IA.
 *
 * Verifican que cualquier payload HTML o atributo de evento proveniente de entradas
 * del usuario o respuestas del modelo se escape ANTES de aplicar el formato Markdown.
 */
describe('renderChatMarkdown (Protección XSS)', () => {
    it('escapa etiquetas <script> y evita su inyección en el DOM', () => {
        const html = renderChatMarkdown('<script>alert("xss")</script>');

        expect(html).not.toContain('<script>');
        expect(html).not.toContain('</script>');
        expect(html).toContain(
            '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;',
        );
    });

    it('neutraliza manejadores de eventos HTML como onerror y onload', () => {
        const payload =
            '<img src=x onerror="fetch(\'https://evil.test\')">\n<svg onload=alert(1)>';
        const html = renderChatMarkdown(payload);

        expect(html).not.toContain('<img');
        expect(html).not.toContain('<svg');
        expect(html).toContain(
            '&lt;img src=x onerror=&quot;fetch(&#39;https://evil.test&#39;)&quot;&gt;',
        );
        expect(html).toContain('&lt;svg onload=alert(1)&gt;');
    });

    it('escapa HTML malicioso incluso combinado con viñetas, negritas y código en línea', () => {
        const payload =
            '- **<a href="javascript:alert(1)">clic</a>** y `<b>tag</b>`';
        const html = renderChatMarkdown(payload);

        expect(html).toContain(
            '<ul><li><strong>&lt;a href=&quot;javascript:alert(1)&quot;&gt;clic&lt;/a&gt;</strong> y <code>&lt;b&gt;tag&lt;/b&gt;</code></li></ul>',
        );
        expect(html).not.toContain('<a ');
        expect(html).not.toContain('<b>');
    });
});
