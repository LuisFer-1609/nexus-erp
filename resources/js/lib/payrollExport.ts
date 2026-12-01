export type PayrollConceptBreakdown = {
    salary: number;
    overtime: number;
    bonus: number;
    delaysPenalty: number;
    absencesPenalty: number;
    earlyLeavePenalty?: number;
    imss: number;
    isr: number;
    customPerceptions?: number;
    customDeductions?: number;
    adjustmentReason?: string;
};

export type PayrollRow = {
    id: number;
    employeeId?: number;
    initials?: string;
    name: string;
    area?: string;
    frequency?: string;
    periodDays?: number;
    hasAttendances?: boolean;
    workedHours?: number;
    lateMinutes?: number;
    earlyLeaves?: number;
    earlyLeaveMinutes?: number;
    justifiedAbsences?: number;
    accountNumber?: string;
    clabe?: string;
    bankName?: string;
    dailyRate: number;
    hourlyOvertimeRate: number;
    days: number;
    delays: number;
    absences: number;
    extra: number;
    concepts?: PayrollConceptBreakdown;
    perceptions: number;
    deductions: number;
    isr?: number;
    imss?: number;
    net: number;
    status: 'Correcto' | 'Revisar';
    tone: 'green' | 'amber';
};

export type PayrollSummary = {
    employees: number;
    perceptions: number;
    deductions: number;
    isr?: number;
    imss?: number;
    net: number;
};

export type PayrollPeriod = {
    id: string;
    code?: string;
    label: string;
    frequency?: string;
    frequencyId?: string;
    expectedDays?: number;
    type?: string;
    status: string;
    stage?: 'Borrador' | 'En Revisión' | 'Aprobado RH' | 'Cerrado';
    tone: 'amber' | 'green' | 'cyan' | 'slate';
    startDate?: string;
    endDate?: string;
    paymentDate?: string;
    summary: PayrollSummary;
    rows: PayrollRow[];
};

export function formatCurrency(amount: number): string {
    return new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN',
        maximumFractionDigits: 0,
    }).format(Math.round(amount));
}

export function recalculateEmployeeRow(
    row: PayrollRow,
    overrides?: Partial<
        Pick<
            PayrollRow,
            | 'days'
            | 'delays'
            | 'absences'
            | 'extra'
            | 'status'
            | 'perceptions'
            | 'deductions'
        >
    > & {
        bonus?: number;
        customPerceptions?: number;
        customDeductions?: number;
        adjustmentReason?: string;
    },
): PayrollRow {
    const days = Math.max(
        0,
        Math.min(365, Number(overrides?.days ?? row.days)),
    );
    const delays = Math.max(0, Number(overrides?.delays ?? row.delays));
    const absences = Math.max(0, Number(overrides?.absences ?? row.absences));
    const extra = Math.max(0, Number(overrides?.extra ?? row.extra));

    const bonus = Number(overrides?.bonus ?? row.concepts?.bonus ?? 0);
    const customPerceptions = Number(
        overrides?.customPerceptions ?? row.concepts?.customPerceptions ?? 0,
    );
    const customDeductions = Number(
        overrides?.customDeductions ?? row.concepts?.customDeductions ?? 0,
    );
    const adjustmentReason =
        overrides?.adjustmentReason ?? row.concepts?.adjustmentReason ?? '';

    const salary = Math.round(days * row.dailyRate);
    const overtime = Math.round(extra * row.hourlyOvertimeRate);
    const calculatedPerceptions = salary + overtime + bonus + customPerceptions;

    const perceptions =
        overrides?.perceptions !== undefined
            ? Math.max(0, Math.round(overrides.perceptions))
            : calculatedPerceptions;

    const delaysPenalty = delays * 50;
    const absencesPenalty = Math.round(absences * row.dailyRate);
    const earlyLeavePenalty = Number(row.concepts?.earlyLeavePenalty ?? 0);
    const imss = Math.round(salary * 0.02725 * 100) / 100;
    const isrRate = perceptions > 10000 ? 0.088 : 0.055;
    const isr =
        Math.round(Math.max(0, perceptions - imss) * isrRate * 100) / 100;

    const calculatedDeductions =
        Math.round(
            (delaysPenalty +
                absencesPenalty +
                earlyLeavePenalty +
                imss +
                isr +
                customDeductions) *
                100,
        ) / 100;

    const deductions =
        overrides?.deductions !== undefined
            ? Math.max(0, Math.round(overrides.deductions * 100) / 100)
            : calculatedDeductions;

    const net = Math.max(0, Math.round((perceptions - deductions) * 100) / 100);
    const hasIncidences = delays > 0 || absences > 0 || customDeductions > 0;
    const status: 'Correcto' | 'Revisar' =
        overrides?.status ?? (hasIncidences ? 'Revisar' : 'Correcto');
    const tone: 'green' | 'amber' = status === 'Correcto' ? 'green' : 'amber';

    return {
        ...row,
        days,
        delays,
        absences,
        extra,
        concepts: {
            salary,
            overtime,
            bonus,
            delaysPenalty,
            absencesPenalty,
            earlyLeavePenalty,
            imss,
            isr,
            customPerceptions,
            customDeductions,
            adjustmentReason,
        },
        perceptions,
        deductions,
        isr,
        imss,
        net,
        status,
        tone,
    };
}

export function exportPayrollToCsv(
    periodLabel: string,
    rows: PayrollRow[],
    summary: PayrollSummary,
): void {
    const headers = [
        'Empleado',
        'Área',
        'Periodicidad',
        'Días trabajados',
        'Días del período',
        'Horas trabajadas',
        'Retardos',
        'Minutos retardo',
        'Salidas anticipadas (min)',
        'Faltas',
        'Horas extra',
        'Sueldo Base (MXN)',
        'Horas Extra $ (MXN)',
        'Bonos/Extras (MXN)',
        'Total Percepciones (MXN)',
        'Descuento Retardos (MXN)',
        'Descuento Salidas Anticipadas (MXN)',
        'Descuento Faltas (MXN)',
        'IMSS Trabajador (MXN)',
        'ISR Retenido (MXN)',
        'Ajustes Manuales (MXN)',
        'Total Deducciones (MXN)',
        'Neto a Pagar (MXN)',
        'Estado',
        'Motivo de Ajuste',
    ];

    const csvRows = [
        [`Reporte Detallado de Pre-nómina — ${periodLabel}`],
        [
            `Fecha de Emisión: ${new Date().toLocaleDateString('es-MX')}`,
            `Total Empleados: ${summary.employees}`,
            `Percepciones Totales: ${formatCurrency(summary.perceptions)}`,
            `Deducciones Totales: ${formatCurrency(summary.deductions)}`,
            `ISR Total: ${formatCurrency(summary.isr ?? 0)}`,
            `IMSS Total: ${formatCurrency(summary.imss ?? 0)}`,
            `Neto Estimado: ${formatCurrency(summary.net)}`,
        ],
        [],
        headers,
        ...rows.map((r) => [
            r.name,
            r.area ?? 'General',
            r.frequency ?? 'Ordinaria',
            String(r.days),
            String(r.periodDays ?? r.days),
            String(r.workedHours ?? 0),
            String(r.delays),
            String(r.lateMinutes ?? 0),
            String(r.earlyLeaveMinutes ?? 0),
            String(r.absences),
            String(r.extra),
            formatCurrency(r.concepts?.salary ?? r.days * r.dailyRate),
            formatCurrency(
                r.concepts?.overtime ?? r.extra * r.hourlyOvertimeRate,
            ),
            formatCurrency(
                (r.concepts?.bonus ?? 0) + (r.concepts?.customPerceptions ?? 0),
            ),
            formatCurrency(r.perceptions),
            formatCurrency(r.concepts?.delaysPenalty ?? r.delays * 50),
            formatCurrency(r.concepts?.earlyLeavePenalty ?? 0),
            formatCurrency(
                r.concepts?.absencesPenalty ?? r.absences * r.dailyRate,
            ),
            formatCurrency(r.imss ?? r.concepts?.imss ?? 0),
            formatCurrency(r.isr ?? r.concepts?.isr ?? 0),
            formatCurrency(r.concepts?.customDeductions ?? 0),
            formatCurrency(r.deductions),
            formatCurrency(r.net),
            r.status,
            r.concepts?.adjustmentReason ?? '',
        ]),
    ];

    // Evita que una hoja de cálculo interprete como fórmula el texto capturado.
    const sanitizeCsvCell = (value: string): string => {
        const str = String(value);
        const safe =
            /^[=+\-@\t\r]/.test(str) && !/^[+-]?\d+(\.\d+)?$/.test(str)
                ? `'${str}`
                : str;

        return `"${safe.replace(/"/g, '""')}"`;
    };

    const content =
        '\uFEFF' +
        csvRows
            .map((line) => line.map((cell) => sanitizeCsvCell(cell)).join(','))
            .join('\n');

    triggerFileDownload(
        content,
        `prenomina-${slugify(periodLabel)}.csv`,
        'text/csv;charset=utf-8;',
    );
}

/**
 * Generador de Layout Bancario estándar mexicano (BBVA, Banorte, Santander) para dispersión de nómina
 */
export function exportBankDispersionLayout(
    bank: 'BBVA' | 'Banorte' | 'Santander',
    periodCode: string,
    rows: PayrollRow[],
): void {
    const today = new Date().toISOString().slice(0, 10).replace(/-/g, '');
    let fileContent = '';
    let fileName = '';

    if (bank === 'BBVA') {
        fileName = `DISPERSION_BBVA_${periodCode}_${today}.txt`;
        const lines = rows.map((r, idx) => {
            const clabe =
                r.clabe ||
                `0121800${String(1000000000 + (r.employeeId ?? idx)).slice(0, 11)}`;
            const amount = r.net.toFixed(2).padStart(13, '0');
            const cleanName = r.name
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .padEnd(30, ' ')
                .slice(0, 30);
            return `001${clabe}${amount}${cleanName}NOMINA NEXUS`;
        });
        fileContent = lines.join('\r\n');
    } else if (bank === 'Banorte') {
        fileName = `DISPERSION_BANORTE_${periodCode}_${today}.txt`;
        const lines = rows.map((r, idx) => {
            const account =
                r.accountNumber ||
                `0${String(200000000 + (r.employeeId ?? idx)).slice(0, 9)}`;
            const amount = r.net.toFixed(2);
            return `01,${account},${amount},PAGO NOMINA NEXUS,${r.name}`;
        });
        fileContent = lines.join('\r\n');
    } else {
        fileName = `DISPERSION_SANTANDER_${periodCode}_${today}.txt`;
        const lines = rows.map((r, idx) => {
            const clabe =
                r.clabe ||
                `0141800${String(1000000000 + (r.employeeId ?? idx)).slice(0, 11)}`;
            const amount = r.net.toFixed(2);
            return `SAN|${clabe}|${amount}|MXN|NOMINA|${r.name}`;
        });
        fileContent = lines.join('\r\n');
    }

    triggerFileDownload(fileContent, fileName, 'text/plain;charset=utf-8;');
}

function slugify(text: string): string {
    return text
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-|-$/g, '');
}

function triggerFileDownload(
    content: string,
    filename: string,
    mime: string,
): void {
    const blob = new Blob([content], { type: mime });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
}
