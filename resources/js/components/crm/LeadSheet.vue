<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Mail, Pencil, Phone, Tag, X } from '@lucide/vue';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
} from '@/components/ui/sheet';
import LeadContactFields from './LeadContactFields.vue';
import LeadTrackingFields from './LeadTrackingFields.vue';
import {
    displayName,
    fieldClass,
    formatDate,
    initials,
    linkClass,
    primaryClass,
    secondaryClass,
    stageColor,
} from './leads';
import type {
    Lead,
    LeadContact,
    LeadLabel,
    Option,
    Responsible,
    Tracking,
} from './leads';

type Activity = {
    id: number;
    activity_type: string;
    description: string | null;
    occurred_at: string;
    author: string | null;
    author_last_name: string | null;
};
type Task = {
    id: number;
    title: string;
    description: string | null;
    due_at: string;
    status: string;
    completed_at: string | null;
};
type Detail = {
    lead: Lead;
    labels: LeadLabel[];
    activities: Activity[];
    tasks: Task[];
};

const props = defineProps<{
    leadId: number;
    stages: Option[];
    responsibles: Responsible[];
    canEdit: boolean;
}>();
const emit = defineEmits<{ restoreFocus: [] }>();
const open = defineModel<boolean>('open', { required: true });
const detail = ref<Detail>();
const loading = ref(false);
const error = ref('');
const removing = ref(false);
const labelError = ref('');
const tab = ref<'activity' | 'notes' | 'tasks'>('activity');
const activityHeading = ref<HTMLElement>();
const editContactButton = ref<HTMLButtonElement>();
const editingContact = ref(false);
const contactSaved = ref(false);
const contact = useForm<LeadContact>({ full_name: '', email: '', phone: '' });
const comment = useForm({ comment: '' });
const label = useForm({ name: '' });
const tracking = useForm<Tracking>({
    lead_stage_id: '',
    priority: '',
    responsible_user_id: '',
});
let pending: AbortController | undefined;

const endpoint = computed(() => '/crm/leads/' + props.leadId);
const visibleActivities = computed(
    () =>
        detail.value?.activities.filter(
            (activity) =>
                tab.value !== 'notes' || activity.activity_type === 'nota',
        ) ?? [],
);
const activityTitles: Record<string, string> = {
    nota: 'Comentario interno',
    llamada: 'Llamada',
    correo: 'Correo',
    reunion: 'Reunión',
    whatsapp: 'WhatsApp',
};

async function loadDetail(syncTracking = false) {
    pending?.abort();
    const controller = new AbortController();
    pending = controller;
    loading.value = true;
    error.value = '';
    try {
        const response = await fetch(endpoint.value, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        });
        if (
            !response.ok ||
            !response.headers.get('content-type')?.includes('application/json')
        ) {
            throw new Error();
        }
        const data: Detail = await response.json();
        if (controller.signal.aborted) return;
        detail.value = data;
        if (syncTracking) {
            tracking.defaults({
                lead_stage_id: data.lead.lead_stage_id,
                priority: data.lead.priority ?? '',
                responsible_user_id: data.lead.responsible_user_id ?? '',
            });
            tracking.resetAndClearErrors();
        }
    } catch {
        if (!controller.signal.aborted)
            error.value = 'No se pudo cargar la ficha del lead.';
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
}

watch(
    [open, () => props.leadId],
    ([visible]) => {
        if (!visible) {
            pending?.abort();
            return;
        }
        detail.value = undefined;
        editingContact.value = false;
        contactSaved.value = false;
        tab.value = 'activity';
        labelError.value = '';
        comment.resetAndClearErrors();
        label.resetAndClearErrors();
        void loadDetail(true);
    },
    { immediate: true },
);
onUnmounted(() => pending?.abort());

function editContact() {
    const lead = detail.value?.lead;
    if (!lead) return;

    contact.defaults({
        full_name: lead.full_name,
        email: lead.email ?? '',
        phone: lead.phone ?? '',
    });
    contact.resetAndClearErrors();
    contactSaved.value = false;
    editingContact.value = true;
}

async function cancelContactEdit() {
    editingContact.value = false;
    await nextTick();
    editContactButton.value?.focus();
}

function saveContact() {
    if (!contact.full_name.trim()) return;

    const leadId = props.leadId;
    contact.patch(endpoint.value + '/contact', {
        preserveScroll: true,
        onSuccess: async () => {
            if (!open.value || props.leadId !== leadId) return;

            editingContact.value = false;
            contactSaved.value = true;
            await loadDetail();
            await nextTick();
            editContactButton.value?.focus();
        },
    });
}

function addComment() {
    if (!comment.comment.trim()) return;
    comment.post(endpoint.value + '/comments', {
        preserveScroll: true,
        onSuccess: async () => {
            comment.reset();
            if (!open.value) return;

            tab.value = 'notes';
            await loadDetail();
            await nextTick();
            activityHeading.value?.scrollIntoView({ block: 'start' });
        },
    });
}

function addLabel() {
    if (!label.name.trim()) return;
    labelError.value = '';
    label.post(endpoint.value + '/labels', {
        preserveScroll: true,
        onSuccess: () => {
            label.reset();
            if (open.value) void loadDetail();
        },
    });
}

function removeLabel(item: LeadLabel) {
    removing.value = true;
    labelError.value = '';
    router.delete(endpoint.value + '/labels/' + item.id, {
        preserveScroll: true,
        onSuccess: () => {
            if (open.value) void loadDetail();
        },
        onError: () => {
            labelError.value = 'No se pudo quitar la etiqueta.';
        },
        onFinish: () => {
            removing.value = false;
        },
    });
}

function saveTracking() {
    tracking.patch(endpoint.value, {
        preserveScroll: true,
        onSuccess: () => {
            if (open.value) void loadDetail(true);
        },
    });
}

function restoreFocus(event: Event) {
    event.preventDefault();
    emit('restoreFocus');
}
</script>

<template>
    <Sheet v-model:open="open">
        <SheetContent
            class="w-full gap-0 bg-slate-50 sm:max-w-2xl"
            @close-auto-focus="restoreFocus"
        >
            <header
                class="shrink-0 border-b border-slate-200 bg-white px-5 py-5 sm:px-7"
            >
                <p class="mb-1 text-xs font-medium text-cyan-800">
                    CRM / Leads / Ficha
                </p>
                <SheetTitle class="pr-5 text-xl font-semibold text-slate-900">{{
                    detail?.lead.full_name ?? 'Ficha del lead'
                }}</SheetTitle>
                <SheetDescription class="sr-only"
                    >Datos de contacto, etiquetas y actividad
                    comercial.</SheetDescription
                >
            </header>
            <div
                v-if="error"
                class="mx-5 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800"
                role="alert"
            >
                {{ error }}
                <button
                    type="button"
                    :class="linkClass"
                    @click="loadDetail(!detail)"
                >
                    Reintentar
                </button>
            </div>
            <p
                v-if="loading && !detail"
                class="p-6 text-sm text-slate-600"
                role="status"
            >
                Cargando ficha…
            </p>
            <div
                v-if="detail"
                class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5 sm:px-7"
            >
                <section
                    aria-label="Datos de contacto"
                    class="rounded-xl border border-slate-200 bg-white p-4"
                >
                    <div class="flex items-start gap-3">
                        <div
                            class="flex size-11 shrink-0 items-center justify-center rounded-full bg-[#23c6c8] text-sm font-bold text-slate-950"
                            aria-hidden="true"
                        >
                            {{ initials(detail.lead.full_name) }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <div
                                class="flex flex-wrap items-center gap-x-3 gap-y-1"
                            >
                                <h3
                                    class="text-base font-semibold break-words text-slate-900"
                                >
                                    {{ detail.lead.full_name }}
                                </h3>
                                <span
                                    class="rounded-full px-2.5 py-1 text-xs font-semibold"
                                    :class="stageColor(detail.lead.stage_code)"
                                    >{{ detail.lead.stage }}</span
                                >
                            </div>
                            <p class="mt-1 text-xs text-slate-500">
                                {{
                                    detail.lead.code ||
                                    'Lead #' + detail.lead.id
                                }}
                                · {{ detail.lead.source }}
                            </p>
                            <p
                                class="mt-1.5 text-sm break-words text-slate-700"
                            >
                                {{
                                    [detail.lead.email, detail.lead.phone]
                                        .filter(Boolean)
                                        .join(' · ') || 'Sin datos de contacto'
                                }}
                            </p>
                        </div>
                    </div>
                    <div
                        v-if="
                            !editingContact &&
                            (canEdit || detail.lead.phone || detail.lead.email)
                        "
                        class="mt-3 flex flex-wrap gap-2"
                    >
                        <a
                            v-if="detail.lead.phone"
                            :href="
                                'tel:' +
                                detail.lead.phone.replace(/[^\d+]/g, '')
                            "
                            :class="secondaryClass"
                            ><Phone class="size-4" /> Llamar</a
                        >
                        <a
                            v-if="detail.lead.email"
                            :href="'mailto:' + detail.lead.email"
                            :class="secondaryClass"
                            ><Mail class="size-4" /> Escribir correo</a
                        >
                        <button
                            v-if="canEdit"
                            ref="editContactButton"
                            type="button"
                            :class="secondaryClass"
                            :disabled="loading"
                            @click="editContact"
                        >
                            <Pencil class="size-4" /> Editar contacto
                        </button>
                    </div>
                    <form
                        v-if="editingContact"
                        aria-label="Editar contacto"
                        class="mt-4 space-y-3 border-t border-slate-200 pt-4"
                        @submit.prevent="saveContact"
                    >
                        <LeadContactFields
                            :form="contact"
                            :errors="contact.errors"
                            focus-name
                        />
                        <div class="flex flex-wrap justify-end gap-2">
                            <button
                                type="button"
                                :class="secondaryClass"
                                :disabled="contact.processing"
                                @click="cancelContactEdit"
                            >
                                Cancelar
                            </button>
                            <button
                                type="submit"
                                :class="primaryClass"
                                :disabled="
                                    contact.processing ||
                                    !contact.isDirty ||
                                    !contact.full_name.trim()
                                "
                            >
                                {{
                                    contact.processing
                                        ? 'Guardando…'
                                        : 'Guardar contacto'
                                }}
                            </button>
                        </div>
                    </form>
                    <p
                        v-if="contactSaved"
                        class="mt-2 text-sm text-emerald-800"
                        role="status"
                    >
                        Datos de contacto guardados.
                    </p>
                    <dl
                        v-if="
                            detail.lead.campaign ||
                            detail.lead.meta_campaign_id ||
                            detail.lead.meta_form_id
                        "
                        class="mt-3 flex flex-wrap gap-x-4 gap-y-1 border-t border-slate-100 pt-3 text-xs text-slate-600"
                    >
                        <div
                            v-if="
                                detail.lead.campaign ||
                                detail.lead.meta_campaign_id
                            "
                        >
                            <dt class="inline font-semibold">Campaña</dt>
                            <dd class="inline">
                                {{
                                    detail.lead.campaign ||
                                    detail.lead.meta_campaign_id
                                }}
                            </dd>
                        </div>
                        <div v-if="detail.lead.meta_form_id">
                            <dt class="inline font-semibold">Formulario</dt>
                            <dd class="inline">
                                {{ detail.lead.meta_form_id }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section
                    class="rounded-xl border border-slate-200 bg-white p-4"
                >
                    <h3
                        class="flex items-center gap-2 text-sm font-semibold text-slate-900"
                    >
                        <Tag class="size-4 text-cyan-800" /> Etiquetas
                    </h3>
                    <ul
                        v-if="detail.labels.length"
                        class="mt-2.5 flex flex-wrap gap-2"
                    >
                        <li
                            v-for="item in detail.labels"
                            :key="item.id"
                            class="inline-flex max-w-full items-center gap-1 rounded-full bg-cyan-50 px-2.5 py-1 text-xs font-semibold text-cyan-900"
                        >
                            <span class="break-all">{{ item.name }}</span>
                            <button
                                v-if="canEdit"
                                type="button"
                                class="flex size-6 shrink-0 items-center justify-center rounded-full hover:bg-cyan-100 focus-visible:outline-2"
                                :aria-label="'Quitar etiqueta ' + item.name"
                                :disabled="removing || loading"
                                @click="removeLabel(item)"
                            >
                                <X class="size-3.5" />
                            </button>
                        </li>
                    </ul>
                    <p v-else class="mt-2 text-sm text-slate-500">
                        Sin etiquetas.
                    </p>
                    <form
                        v-if="canEdit"
                        class="mt-3 flex gap-2"
                        @submit.prevent="addLabel"
                    >
                        <input
                            v-model="label.name"
                            aria-label="Nueva etiqueta"
                            maxlength="40"
                            :class="fieldClass"
                            placeholder="Escribe una etiqueta"
                        />
                        <button
                            :class="secondaryClass"
                            :disabled="
                                label.processing ||
                                removing ||
                                loading ||
                                !label.name.trim()
                            "
                        >
                            Añadir
                        </button>
                    </form>
                    <p
                        v-if="label.errors.name || labelError"
                        class="mt-2 text-xs text-red-700"
                        role="alert"
                    >
                        {{ label.errors.name || labelError }}
                    </p>
                </section>

                <section
                    class="rounded-xl border border-slate-200 bg-white p-4"
                >
                    <h3 class="mb-3 text-sm font-semibold text-slate-900">
                        Seguimiento
                    </h3>
                    <form
                        v-if="canEdit"
                        class="space-y-3"
                        @submit.prevent="saveTracking"
                    >
                        <LeadTrackingFields
                            :form="tracking"
                            :errors="tracking.errors"
                            :stages="stages"
                            :responsibles="responsibles"
                        />
                        <div class="flex justify-end">
                            <button
                                :class="secondaryClass"
                                :disabled="
                                    tracking.processing ||
                                    loading ||
                                    !tracking.isDirty
                                "
                            >
                                Guardar seguimiento
                            </button>
                        </div>
                    </form>
                    <p v-else class="text-sm text-slate-600">
                        {{
                            displayName(
                                detail.lead.responsible,
                                detail.lead.responsible_last_name,
                            ) || 'Sin asignar'
                        }}
                        ·
                        {{
                            detail.lead.priority
                                ? 'Prioridad ' + detail.lead.priority
                                : 'Sin prioridad'
                        }}
                    </p>
                </section>

                <section
                    class="rounded-xl border border-slate-200 bg-white p-4"
                >
                    <h3
                        ref="activityHeading"
                        class="text-base font-semibold text-slate-900"
                    >
                        Actividad del lead
                    </h3>
                    <div
                        class="mt-2 flex gap-4 border-b border-slate-200"
                        role="group"
                        aria-label="Vista de actividad"
                    >
                        <button
                            v-for="option in [
                                { value: 'activity', label: 'Actividad' },
                                { value: 'notes', label: 'Comentarios' },
                                { value: 'tasks', label: 'Tareas' },
                            ] as const"
                            :key="option.value"
                            type="button"
                            :aria-pressed="tab === option.value"
                            class="min-h-10 border-b-2 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-cyan-700"
                            :class="
                                tab === option.value
                                    ? 'border-cyan-600 text-cyan-800'
                                    : 'border-transparent text-slate-500 hover:text-slate-900'
                            "
                            @click="tab = option.value"
                        >
                            {{ option.label }}
                        </button>
                    </div>
                    <template v-if="tab === 'tasks'">
                        <p
                            v-if="!detail.tasks.length"
                            class="py-4 text-sm text-slate-500"
                        >
                            No hay tareas registradas.
                        </p>
                        <ul v-else class="divide-y divide-slate-100">
                            <li
                                v-for="task in detail.tasks"
                                :key="task.id"
                                class="py-3"
                            >
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2 text-sm"
                                >
                                    <span
                                        class="font-semibold text-slate-900"
                                        >{{ task.title }}</span
                                    >
                                    <span
                                        class="rounded-full bg-slate-100 px-2 py-1 text-xs text-slate-700 capitalize"
                                        >{{
                                            task.completed_at
                                                ? 'Completada'
                                                : task.status
                                        }}</span
                                    >
                                </div>
                                <p class="mt-1 text-xs text-slate-500">
                                    {{ formatDate(task.due_at) }}
                                </p>
                                <p
                                    v-if="task.description"
                                    class="mt-1 text-sm break-words whitespace-pre-wrap text-slate-600"
                                >
                                    {{ task.description }}
                                </p>
                            </li>
                        </ul>
                    </template>
                    <template v-else>
                        <p
                            v-if="tab === 'notes' && !visibleActivities.length"
                            class="py-4 text-sm text-slate-500"
                        >
                            Todavía no hay comentarios.
                        </p>
                        <ol
                            v-else
                            class="mt-4 ml-1.5 border-l border-slate-200 pl-5"
                        >
                            <li
                                v-for="activity in visibleActivities"
                                :key="activity.id"
                                class="relative pb-5"
                            >
                                <span
                                    class="absolute top-1 -left-[25px] size-2.5 rounded-full ring-4 ring-white"
                                    :class="
                                        activity.activity_type === 'nota'
                                            ? 'bg-amber-500'
                                            : 'bg-cyan-500'
                                    "
                                    aria-hidden="true"
                                ></span>
                                <p class="text-xs text-slate-500">
                                    {{
                                        [
                                            formatDate(activity.occurred_at),
                                            displayName(
                                                activity.author,
                                                activity.author_last_name,
                                            ),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')
                                    }}
                                </p>
                                <h4
                                    class="mt-1 text-sm font-semibold text-slate-900 capitalize"
                                >
                                    {{
                                        activityTitles[
                                            activity.activity_type
                                        ] ||
                                        activity.activity_type.replaceAll(
                                            '_',
                                            ' ',
                                        )
                                    }}
                                </h4>
                                <p
                                    v-if="activity.description"
                                    class="mt-1 text-sm break-words whitespace-pre-wrap text-slate-700"
                                >
                                    {{ activity.description }}
                                </p>
                            </li>
                            <li v-if="tab === 'activity'" class="relative pb-2">
                                <span
                                    class="absolute top-1 -left-[25px] size-2.5 rounded-full bg-cyan-500 ring-4 ring-white"
                                    aria-hidden="true"
                                ></span>
                                <p class="text-xs text-slate-500">
                                    {{ formatDate(detail.lead.created_at) }}
                                </p>
                                <h4
                                    class="mt-1 text-sm font-semibold text-slate-900"
                                >
                                    {{
                                        detail.lead.meta_form_id
                                            ? 'Lead capturado automáticamente'
                                            : 'Lead registrado'
                                    }}
                                </h4>
                                <p class="mt-1 text-sm text-slate-600">
                                    {{ detail.lead.source }}
                                </p>
                            </li>
                        </ol>
                    </template>
                </section>
            </div>
            <form
                v-if="detail && canEdit && tab !== 'tasks'"
                class="shrink-0 border-t border-slate-200 bg-white px-5 py-4 sm:px-7"
                @submit.prevent="addComment"
            >
                <label
                    class="block text-xs font-semibold text-slate-700"
                    for="lead-comment"
                    >Comentario interno</label
                >
                <div
                    class="mt-1.5 flex flex-wrap items-end gap-2 sm:flex-nowrap"
                >
                    <textarea
                        id="lead-comment"
                        v-model="comment.comment"
                        :class="fieldClass"
                        class="max-h-28 min-w-0 flex-1 resize-y py-2"
                        rows="2"
                        maxlength="4000"
                        placeholder="Escribe una nota de seguimiento…"
                    />
                    <button
                        :class="primaryClass"
                        :disabled="
                            comment.processing ||
                            loading ||
                            !comment.comment.trim()
                        "
                    >
                        Agregar comentario
                    </button>
                </div>
                <p
                    v-if="comment.errors.comment"
                    class="mt-1 text-xs text-red-700"
                    role="alert"
                >
                    {{ comment.errors.comment }}
                </p>
            </form>
        </SheetContent>
    </Sheet>
</template>
