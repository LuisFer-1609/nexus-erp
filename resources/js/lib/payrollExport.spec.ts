import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import {
    exportPayrollToCsv,
    type PayrollRow,
    type PayrollSummary,
} from './payrollExport';

/**
 * Pruebas unitarias de seguridad (CSV Formula Injection) para exportación de pre-nómina.
 *
 * Verifican que nombres o campos que comiencen con '=', '+', '-', '@', '\t' o '\r'
 * sean neutralizados con apóstrofe inicial para evitar ejecución de fórmulas en Excel/Sheets,
 * sin alterar importes numéricos legítimos.
 */
describe('exportPayrollToCsv (Protección contra CSV Formula Injection)', () => {
    let capturedCsv = '';
    const originalBlob = globalThis.Blob;

    beforeEach(() => {
        capturedCsv = '';

        class MockBlob {
            constructor(parts: BlobPart[]) {
                capturedCsv = parts
                    .map((p) => (typeof p === 'string' ? p : ''))
                    .join('');
            }
        }

        vi.stubGlobal('Blob', MockBlob);
        vi.stubGlobal('URL', {
            createObjectURL: vi.fn(() => 'blob:mock-csv'),
            revokeObjectURL: vi.fn(),
        });
        vi.stubGlobal('document', {
            createElement: vi.fn(() => ({
                href: '',
                download: '',
                click: vi.fn(),
            })),
            body: {
                appendChild: vi.fn(),
                removeChild: vi.fn(),
            },
        });
    });

    afterEach(() => {
        vi.stubGlobal('Blob', originalBlob);
        vi.unstubAllGlobals();
    });

    it('neutraliza fórmulas maliciosas en celdas de texto al exportar CSV', () => {
        const maliciousRows: PayrollRow[] = [
            {
                id: 1,
                name: "=CMD|'/C calc'!A0",
                area: '@SUM(1+1)*cmd',
                dailyRate: 500,
                hourlyOvertimeRate: 120,
                days: 15,
                delays: 0,
                absences: 0,
                extra: 0,
                perceptions: 7500,
                deductions: 500,
                net: 7000,
                status: 'Correcto',
                tone: 'green',
            },
            {
                id: 2,
                name: '+HYPERLINK("http://evil.test","click")',
                area: '-2+3+cmd',
                dailyRate: 400,
                hourlyOvertimeRate: 100,
                days: 15,
                delays: 1,
                absences: 0,
                extra: 2,
                perceptions: 6200,
                deductions: 450,
                net: 5750,
                status: 'Revisar',
                tone: 'amber',
            },
        ];

        const summary: PayrollSummary = {
            employees: 2,
            perceptions: 13700,
            deductions: 950,
            isr: 500,
            imss: 450,
            net: 12750,
        };

        exportPayrollToCsv('Noviembre 2026', maliciousRows, summary);

        expect(capturedCsv).toContain("\"'=CMD|'/C calc'!A0\"");
        expect(capturedCsv).toContain('"\'@SUM(1+1)*cmd"');
        expect(capturedCsv).toContain(
            '"\'+HYPERLINK(""http://evil.test"",""click"")"',
        );
        expect(capturedCsv).toContain('"\'-2+3+cmd"');
        // No neutraliza montos o cantidades numéricas válidas
        expect(capturedCsv).toContain('"15"');
        expect(capturedCsv).toContain('"Correcto"');
    });
});
