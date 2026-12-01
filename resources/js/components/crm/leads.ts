export type Option = { id: number; name: string };
export type Responsible = Option & { last_name: string | null };
export type Source = Option & { code: string };
export type LeadLabel = { id: number; name: string };
export type LeadContact = { full_name: string; email: string; phone: string };

export type Lead = {
    id: number;
    code: string | null;
    full_name: string;
    email: string | null;
    phone: string | null;
    stage: string;
    stage_code: string;
    lead_stage_id: number;
    source: string;
    priority: string | null;
    responsible_user_id: number | null;
    responsible: string | null;
    responsible_last_name: string | null;
    campaign: string | null;
    meta_page_id: string | null;
    meta_form_id: string | null;
    meta_campaign_id: string | null;
    created_at: string;
};

export type Tracking = {
    lead_stage_id: number | '';
    priority: string;
    responsible_user_id: number | '';
};

export const priorities = [
    { value: 'alta', label: 'Alta' },
    { value: 'media', label: 'Media' },
    { value: 'baja', label: 'Baja' },
];

export const fieldClass =
    'min-h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm text-slate-800 outline-none focus-visible:border-cyan-600 focus-visible:ring-1 focus-visible:ring-cyan-600';
export const primaryClass =
    'inline-flex min-h-10 items-center justify-center gap-2 rounded-lg bg-[#23c6c8] px-4 text-sm font-semibold text-slate-950 transition hover:bg-[#1bb2b4] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-cyan-700 disabled:opacity-50';
export const secondaryClass =
    'inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-slate-200 bg-white px-3 text-sm font-medium text-slate-700 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-cyan-700 disabled:opacity-50';
export const linkClass =
    'rounded font-semibold text-cyan-800 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-cyan-700';

const stageColors: Record<string, string> = {
    nuevo: 'bg-sky-50 text-sky-800',
    contactado: 'bg-amber-50 text-amber-800',
    negociacion: 'bg-violet-50 text-violet-800',
    cerrado: 'bg-emerald-50 text-emerald-800',
};
const priorityColors: Record<string, string> = {
    alta: 'bg-amber-50 text-amber-800',
    media: 'bg-sky-50 text-sky-800',
    baja: 'bg-emerald-50 text-emerald-800',
};

export function stageColor(code: string) {
    return stageColors[code] ?? 'bg-slate-100 text-slate-700';
}

export function priorityColor(priority: string) {
    return priorityColors[priority] ?? 'bg-slate-100 text-slate-700';
}

export function initials(name: string) {
    return name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word[0])
        .join('')
        .toUpperCase();
}

export function displayName(name: string | null, lastName: string | null) {
    return [name, lastName].filter(Boolean).join(' ');
}

const dateTime = new Intl.DateTimeFormat('es-MX', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

export function formatDate(value: string | null) {
    if (!value) return '—';

    const date = new Date(value.replace(' ', 'T'));

    return Number.isNaN(date.getTime()) ? '—' : dateTime.format(date);
}
