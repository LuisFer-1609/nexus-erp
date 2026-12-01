<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    Filter,
    List,
    Search,
    Users,
} from '@lucide/vue';
import { ref, watch } from 'vue';
import LeadSheet from '@/components/crm/LeadSheet.vue';
import NewLeadSheet from '@/components/crm/NewLeadSheet.vue';
import {
    displayName,
    fieldClass,
    formatDate,
    initials,
    linkClass,
    priorities,
    priorityColor,
    secondaryClass,
    stageColor,
} from '@/components/crm/leads';
import type {
    Lead,
    LeadLabel,
    Option,
    Responsible,
    Source,
} from '@/components/crm/leads';
import NexusPageHeader from '@/components/nexus/NexusPageHeader.vue';

type Filters = {
    q?: string;
    stage?: string;
    source?: string;
    responsible?: string;
    priority?: string;
};
type Row = Lead & {
    labels: LeadLabel[];
    last_activity: string | null;
    next_action: string | null;
};
const props = defineProps<{
    leads: {
        data: Row[];
        total: number;
        from: number | null;
        to: number | null;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: Filters;
    stages: Option[];
    sources: Source[];
    responsibles: Responsible[];
    stageCounts: Record<string, number>;
    canEdit: boolean;
}>();

const view = ref<'list' | 'funnel'>('list');
const filters = ref<Filters>({});
const selectedId = ref<number>();
const sheetOpen = ref(false);
const listHeading = ref<HTMLElement>();
let trigger: HTMLElement | undefined;

watch(
    () => props.filters,
    (current) => {
        filters.value = { ...current };
    },
    { immediate: true },
);

function applyFilters() {
    const params = Object.fromEntries(
        Object.entries(filters.value).filter(([, value]) => value),
    );
    router.get('/crm/leads', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function selectStage(id: number) {
    filters.value.stage = String(id);
    view.value = 'list';
    applyFilters();
}

function openLead(lead: Lead, event: MouseEvent) {
    trigger = event.currentTarget as HTMLElement;
    selectedId.value = lead.id;
    sheetOpen.value = true;
}

function restoreFocus() {
    (trigger?.isConnected ? trigger : listHeading.value)?.focus();
}
</script>

<template>
    <Head title="Leads" />
    <NexusPageHeader
        eyebrow="CRM / Leads"
        title="Leads"
        description="Gestiona, prioriza y da seguimiento a las oportunidades comerciales."
    >
        <template v-if="canEdit" #action>
            <NewLeadSheet
                :stages="stages"
                :sources="sources"
                :responsibles="responsibles"
            />
        </template>
    </NexusPageHeader>

    <div
        class="mb-4 inline-flex rounded-lg border border-slate-200 bg-white p-0.5"
        role="group"
        aria-label="Vista de leads"
    >
        <button
            v-for="option in [
                { value: 'list', label: 'Lista', icon: List },
                { value: 'funnel', label: 'Embudo', icon: Filter },
            ] as const"
            :key="option.value"
            type="button"
            :aria-pressed="view === option.value"
            class="inline-flex min-h-9 items-center gap-2 rounded-md px-4 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-cyan-700"
            :class="
                view === option.value
                    ? 'bg-[#23c6c8] text-slate-950'
                    : 'text-slate-600 hover:bg-slate-50'
            "
            @click="view = option.value"
        >
            <component :is="option.icon" class="size-4" aria-hidden="true" />{{
                option.label
            }}
        </button>
    </div>

    <form
        role="search"
        aria-label="Filtros de leads"
        class="mb-5 grid gap-2 rounded-xl border border-slate-200 bg-white p-3 sm:grid-cols-2 xl:grid-cols-[repeat(4,minmax(0,1fr))_minmax(14rem,1.6fr)]"
        @submit.prevent="applyFilters"
    >
        <select
            v-model="filters.stage"
            aria-label="Etapa"
            :class="fieldClass"
            @change="applyFilters"
        >
            <option :value="undefined">Etapa: todas</option>
            <option
                v-for="stage in stages"
                :key="stage.id"
                :value="String(stage.id)"
            >
                {{ stage.name }}
            </option>
        </select>
        <select
            v-model="filters.source"
            aria-label="Origen"
            :class="fieldClass"
            @change="applyFilters"
        >
            <option :value="undefined">Origen: todos</option>
            <option
                v-for="source in sources"
                :key="source.id"
                :value="String(source.id)"
            >
                {{ source.name }}
            </option>
        </select>
        <select
            v-model="filters.responsible"
            aria-label="Responsable"
            :class="fieldClass"
            @change="applyFilters"
        >
            <option :value="undefined">Responsable: todos</option>
            <option value="0">Sin asignar</option>
            <option
                v-for="person in responsibles"
                :key="person.id"
                :value="String(person.id)"
            >
                {{ person.name }} {{ person.last_name }}
            </option>
        </select>
        <select
            v-model="filters.priority"
            aria-label="Prioridad"
            :class="fieldClass"
            @change="applyFilters"
        >
            <option :value="undefined">Prioridad: todas</option>
            <option
                v-for="priority in priorities"
                :key="priority.value"
                :value="priority.value"
            >
                {{ priority.label }}
            </option>
        </select>
        <div class="relative sm:col-span-2 xl:col-span-1">
            <input
                v-model.trim="filters.q"
                type="search"
                aria-label="Nombre, correo o campaña"
                placeholder="Nombre, correo o campaña…"
                maxlength="120"
                :class="fieldClass"
                class="bg-slate-50 pr-10"
                @search="applyFilters"
            />
            <button
                type="submit"
                aria-label="Buscar"
                class="absolute inset-y-0 right-1 flex w-8 items-center justify-center rounded-md text-slate-500 hover:text-cyan-800 focus-visible:outline-2 focus-visible:outline-cyan-700"
            >
                <Search class="size-4" />
            </button>
        </div>
    </form>

    <section
        v-if="view === 'funnel'"
        class="mb-5 rounded-xl border border-slate-200 bg-white p-4"
    >
        <h2 class="text-base font-semibold text-slate-900">Embudo por etapa</h2>
        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <button
                v-for="stage in stages"
                :key="stage.id"
                type="button"
                class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-left hover:border-cyan-600 hover:bg-cyan-50 focus-visible:outline-2 focus-visible:outline-cyan-700"
                @click="selectStage(stage.id)"
            >
                <span class="block text-sm font-medium text-slate-600">{{
                    stage.name
                }}</span>
                <span
                    class="mt-1 block text-2xl font-semibold text-cyan-900 tabular-nums"
                    >{{ stageCounts[stage.id] ?? 0 }}</span
                >
            </button>
        </div>
    </section>

    <section
        aria-labelledby="leads-title"
        class="overflow-hidden rounded-xl border border-slate-200 bg-white"
    >
        <header class="px-4 py-4 sm:px-5">
            <h2
                id="leads-title"
                ref="listHeading"
                tabindex="-1"
                class="text-base font-semibold text-slate-900"
            >
                {{
                    Object.values(props.filters).some(Boolean)
                        ? 'Resultados'
                        : 'Todos los leads'
                }}
            </h2>
            <p class="mt-0.5 text-xs text-slate-600">
                {{ leads.total }}
                {{ leads.total === 1 ? 'registro' : 'registros' }} · Ordenados
                por actividad reciente
            </p>
        </header>

        <div
            v-if="leads.data.length === 0"
            class="border-t border-slate-200 px-4 py-12 text-center"
        >
            <Users class="mx-auto size-7 text-slate-400" aria-hidden="true" />
            <p class="mt-2 text-sm font-medium text-slate-700">
                {{
                    Object.values(props.filters).some(Boolean)
                        ? 'No hay leads que coincidan con los filtros.'
                        : 'Aún no hay leads registrados.'
                }}
            </p>
            <button
                v-if="Object.values(props.filters).some(Boolean)"
                type="button"
                :class="linkClass"
                class="mt-3 text-sm"
                @click="
                    filters = {};
                    applyFilters();
                "
            >
                Limpiar filtros
            </button>
        </div>
        <div v-else class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-sm">
                <thead
                    class="border-y border-slate-200 bg-slate-50 text-xs font-semibold whitespace-nowrap text-slate-600"
                >
                    <tr>
                        <th scope="col" class="px-4 py-3 sm:pl-5">Lead</th>
                        <th scope="col" class="px-3 py-3">Origen</th>
                        <th scope="col" class="px-3 py-3">Etapa</th>
                        <th scope="col" class="px-3 py-3">Prioridad</th>
                        <th scope="col" class="px-3 py-3">Responsable</th>
                        <th scope="col" class="px-3 py-3">Última actividad</th>
                        <th scope="col" class="px-3 py-3">Próxima acción</th>
                        <th scope="col" class="px-4 py-3">
                            <span class="sr-only">Ficha</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="lead in leads.data"
                        :key="lead.id"
                        class="even:bg-slate-50/80 hover:bg-cyan-50/60"
                    >
                        <th scope="row" class="px-4 py-3 font-normal sm:pl-5">
                            <div class="flex items-start gap-3">
                                <span
                                    class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-sky-100 text-xs font-semibold text-sky-800"
                                    aria-hidden="true"
                                    >{{ initials(lead.full_name) }}</span
                                >
                                <div class="max-w-64 min-w-36">
                                    <span
                                        class="block font-semibold break-words text-slate-900"
                                        >{{ lead.full_name }}</span
                                    >
                                    <span
                                        class="mt-0.5 block text-xs break-words text-slate-600"
                                        >{{
                                            lead.email ||
                                            lead.phone ||
                                            'Sin datos de contacto'
                                        }}</span
                                    >
                                    <ul
                                        v-if="lead.labels.length"
                                        class="mt-1.5 flex flex-wrap gap-1"
                                        aria-label="Etiquetas"
                                    >
                                        <li
                                            v-for="label in lead.labels"
                                            :key="label.id"
                                            class="rounded-full bg-cyan-50 px-2 py-0.5 text-[11px] font-semibold break-all text-cyan-900"
                                        >
                                            {{ label.name }}
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </th>
                        <td class="px-3 py-3 text-slate-700">
                            {{ lead.source }}
                        </td>
                        <td class="px-3 py-3">
                            <span
                                class="inline-block rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap"
                                :class="stageColor(lead.stage_code)"
                                >{{ lead.stage }}</span
                            >
                        </td>
                        <td class="px-3 py-3">
                            <span
                                v-if="lead.priority"
                                class="inline-block rounded-full px-2.5 py-1 text-xs font-semibold capitalize"
                                :class="priorityColor(lead.priority)"
                                >{{ lead.priority }}</span
                            ><span v-else class="text-slate-500">—</span>
                        </td>
                        <td class="px-3 py-3 text-slate-700">
                            {{
                                displayName(
                                    lead.responsible,
                                    lead.responsible_last_name,
                                ) || 'Sin asignar'
                            }}
                        </td>
                        <td
                            class="px-3 py-3 text-xs whitespace-nowrap text-slate-600"
                        >
                            {{
                                formatDate(
                                    lead.last_activity || lead.created_at,
                                )
                            }}
                        </td>
                        <td
                            class="px-3 py-3 text-xs whitespace-nowrap text-slate-600"
                        >
                            {{ formatDate(lead.next_action) }}
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <button
                                type="button"
                                :class="linkClass"
                                class="min-h-9 text-sm"
                                :aria-label="'Ver ficha de ' + lead.full_name"
                                @click="openLead(lead, $event)"
                            >
                                Ver ficha
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <nav
            v-if="leads.last_page > 1 || leads.prev_page_url"
            aria-label="Páginas de leads"
            class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 px-4 py-3 text-sm text-slate-600"
        >
            <span v-if="leads.from"
                >{{ leads.from }}–{{ leads.to }} de {{ leads.total }}</span
            >
            <div class="ml-auto flex gap-2">
                <Link
                    v-if="leads.prev_page_url"
                    :href="leads.prev_page_url"
                    :class="secondaryClass"
                    preserve-state
                    ><ArrowLeft class="size-4" /> Anterior</Link
                >
                <Link
                    v-if="leads.next_page_url"
                    :href="leads.next_page_url"
                    :class="secondaryClass"
                    preserve-state
                    >Siguiente <ArrowRight class="size-4"
                /></Link>
            </div>
        </nav>
    </section>

    <LeadSheet
        v-if="selectedId !== undefined"
        v-model:open="sheetOpen"
        :lead-id="selectedId"
        :stages="stages"
        :responsibles="responsibles"
        :can-edit="canEdit"
        @restore-focus="restoreFocus"
    />
</template>
