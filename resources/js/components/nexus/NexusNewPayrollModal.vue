<script setup lang="ts">
import { Calendar, CheckCircle2, PlusCircle, Users, X } from '@lucide/vue';
import { ElOption, ElSelect } from 'element-plus';
import { computed, ref, watch } from 'vue';
import NexusViewTransition from '@/components/nexus/NexusViewTransition.vue';

export type FrequencyOption = {
    id: string;
    code?: string;
    name: string;
    days?: number;
    employeeCount?: number;
};

const props = defineProps<{
    open: boolean;
    frequencies?: FrequencyOption[];
}>();

const emit = defineEmits<{
    close: [];
    create: [
        payload: {
            title: string;
            type: string;
            frequency: string;
            frequencyId: number | null;
            startDate: string;
            endDate: string;
            paymentDate: string;
            groupBy: string;
            annualTaxAdjustment: boolean;
        },
    ];
}>();

const selectableFrequencies = computed<FrequencyOption[]>(() => {
    const fromProps = (props.frequencies ?? []).filter((f) => f.id !== 'todas');
    if (fromProps.length > 0) {
        return fromProps;
    }

    return [
        {
            id: '1',
            code: 'semanal',
            name: 'Semanal',
            days: 7,
            employeeCount: 0,
        },
        {
            id: '2',
            code: 'quincenal',
            name: 'Quincenal',
            days: 15,
            employeeCount: 0,
        },
        {
            id: '3',
            code: 'mensual',
            name: 'Mensual',
            days: 30,
            employeeCount: 0,
        },
    ];
});

const formatDateIso = (date: Date): string => {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
};

const addDaysIso = (isoDate: string, daysToAdd: number): string => {
    const [y, m, d] = isoDate.split('-').map(Number);
    if (!y || !m || !d) {
        return isoDate;
    }
    const dt = new Date(y, m - 1, d);
    dt.setDate(dt.getDate() + daysToAdd);

    return formatDateIso(dt);
};

const defaultRangeForFrequency = (
    freq: FrequencyOption,
): { start: string; end: string } => {
    const now = new Date();
    const year = now.getFullYear();
    const month = now.getMonth();
    const days = freq.days ?? 15;

    if (days === 7) {
        // Lunes a Domingo de la semana actual (7 días exactos)
        const dayOfWeek = now.getDay(); // 0 = domingo, 1 = lunes
        const diffToMonday = dayOfWeek === 0 ? -6 : 1 - dayOfWeek;
        const monday = new Date(year, month, now.getDate() + diffToMonday);
        const sunday = new Date(monday);
        sunday.setDate(monday.getDate() + 6);

        return { start: formatDateIso(monday), end: formatDateIso(sunday) };
    }

    if (days >= 28 && days <= 31) {
        const firstDay = new Date(year, month, 1);
        const lastDay = new Date(year, month + 1, 0);

        return { start: formatDateIso(firstDay), end: formatDateIso(lastDay) };
    }

    if (days === 15) {
        if (now.getDate() <= 15) {
            return {
                start: formatDateIso(new Date(year, month, 1)),
                end: formatDateIso(new Date(year, month, 15)),
            };
        }

        return {
            start: formatDateIso(new Date(year, month, 16)),
            end: formatDateIso(new Date(year, month + 1, 0)),
        };
    }

    // Cualquier frecuencia personalizada del catálogo (ej. 10, 12, 14, 45, 60 días)
    const start = formatDateIso(now);

    return { start, end: addDaysIso(start, Math.max(0, days - 1)) };
};

const title = ref('');
const type = ref('Nómina ordinaria');
const selectedFrequencyId = ref<string>('');
const startDate = ref('');
const endDate = ref('');
const paymentDate = ref('');
const groupBy = ref('Empleado');
const annualTaxAdjustment = ref(false);

const selectedFrequencyObj = computed<FrequencyOption | undefined>(
    () =>
        selectableFrequencies.value.find(
            (f) => f.id === selectedFrequencyId.value,
        ) ?? selectableFrequencies.value[0],
);

const applyDefaultForFrequency = (freq: FrequencyOption): void => {
    selectedFrequencyId.value = freq.id;
    const range = defaultRangeForFrequency(freq);
    startDate.value = range.start;
    endDate.value = range.end;
    paymentDate.value = range.end;
};

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            const initial =
                selectableFrequencies.value.find(
                    (f) => f.id === selectedFrequencyId.value,
                ) ??
                selectableFrequencies.value.find((f) =>
                    f.name.toLowerCase().includes('quinc'),
                ) ??
                selectableFrequencies.value[0];
            if (initial) {
                applyDefaultForFrequency(initial);
            }
        }
    },
    { immediate: true },
);

const handleFrequencyChange = (nextId: string): void => {
    const freq = selectableFrequencies.value.find(
        (f) => f.id === String(nextId),
    );
    if (freq) {
        applyDefaultForFrequency(freq);
    }
};

const handleStartDateChange = (): void => {
    if (!startDate.value || !selectedFrequencyObj.value) {
        return;
    }
    const days = selectedFrequencyObj.value.days ?? 15;
    const [y, m, d] = startDate.value.split('-').map(Number);

    if (y && m && d && days >= 28 && days <= 31 && d === 1) {
        const lastDay = formatDateIso(new Date(y, m, 0));
        endDate.value = lastDay;
        paymentDate.value = lastDay;

        return;
    }

    if (y && m && d && days === 15 && d === 16) {
        const lastDay = formatDateIso(new Date(y, m, 0));
        endDate.value = lastDay;
        paymentDate.value = lastDay;

        return;
    }

    const computedEnd = addDaysIso(startDate.value, Math.max(0, days - 1));
    endDate.value = computedEnd;
    paymentDate.value = computedEnd;
};

const cycleDurationDays = computed<number>(() => {
    if (!startDate.value || !endDate.value) {
        return selectedFrequencyObj.value?.days ?? 15;
    }
    const [sy, sm, sd] = startDate.value.split('-').map(Number);
    const [ey, em, ed] = endDate.value.split('-').map(Number);
    if (!sy || !sm || !sd || !ey || !em || !ed) {
        return selectedFrequencyObj.value?.days ?? 15;
    }
    const diffMs =
        new Date(ey, em - 1, ed).getTime() - new Date(sy, sm - 1, sd).getTime();

    return Math.max(1, Math.round(diffMs / 86400000) + 1);
});

const dateRangeError = computed<string | null>(() => {
    if (startDate.value && endDate.value && endDate.value < startDate.value) {
        return 'La fecha de fin no puede ser anterior a la fecha de inicio.';
    }

    return null;
});

const handleSave = (): void => {
    if (dateRangeError.value || !selectedFrequencyObj.value) {
        return;
    }
    const freqName = selectedFrequencyObj.value.name;
    const numericId = Number(selectedFrequencyObj.value.id);

    emit('create', {
        title: title.value.trim() || `Nómina ${freqName} ${startDate.value}`,
        type: type.value,
        frequency: freqName,
        frequencyId:
            Number.isFinite(numericId) && numericId > 0 ? numericId : null,
        startDate: startDate.value,
        endDate: endDate.value,
        paymentDate: paymentDate.value || endDate.value,
        groupBy: groupBy.value,
        annualTaxAdjustment: annualTaxAdjustment.value,
    });
};
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open"
                class="fixed inset-0 z-50 flex justify-end bg-slate-950/40 backdrop-blur-[2px]"
                @click.self="emit('close')"
            >
                <NexusViewTransition direction="left" appear>
                    <aside
                        class="flex h-full w-full max-w-lg flex-col border-l border-slate-200 bg-white shadow-2xl"
                    >
                        <!-- Header -->
                        <div
                            class="flex items-center justify-between border-b border-slate-100 px-6 py-5"
                        >
                            <div class="flex items-center gap-3">
                                <div
                                    class="flex size-9 items-center justify-center rounded-lg bg-cyan-50 text-[#139b9e]"
                                >
                                    <PlusCircle class="size-4" />
                                </div>
                                <div>
                                    <h3
                                        class="text-sm font-semibold text-slate-900"
                                    >
                                        Nueva Pre-Nómina
                                    </h3>
                                    <p class="text-xs text-slate-500">
                                        Configura cualquier periodicidad del
                                        catálogo y fechas del ciclo
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                class="inline-flex size-8 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                                aria-label="Cerrar modal"
                                @click="emit('close')"
                            >
                                <X class="size-4" />
                            </button>
                        </div>

                        <!-- Form Content -->
                        <div
                            class="flex-1 space-y-5 overflow-y-auto px-6 py-5 text-xs text-slate-700"
                        >
                            <div>
                                <label
                                    class="mb-1 block font-medium text-slate-700"
                                >
                                    Título / Identificador
                                </label>
                                <input
                                    v-model="title"
                                    type="text"
                                    placeholder="Ej. Nómina 2da Quincena Noviembre 2026"
                                    class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-800 focus:border-[#23c6c8] focus:ring-1 focus:ring-[#23c6c8] focus:outline-none"
                                />
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label
                                        class="mb-1 block font-medium text-slate-700"
                                    >
                                        Tipo de Pre-Nómina
                                    </label>
                                    <ElSelect v-model="type" class="w-full">
                                        <ElOption
                                            label="Nómina Ordinaria"
                                            value="Nómina ordinaria"
                                        />
                                        <ElOption
                                            label="Nómina Extraordinaria"
                                            value="Nómina extraordinaria"
                                        />
                                        <ElOption
                                            label="Finiquito Ordinario"
                                            value="Finiquito Ordinario"
                                        />
                                        <ElOption
                                            label="Aguinaldo / Bonos"
                                            value="Aguinaldo"
                                        />
                                    </ElSelect>
                                </div>
                                <div>
                                    <label
                                        class="mb-1 block font-medium text-slate-700"
                                    >
                                        Periodicidad de Pago
                                    </label>
                                    <ElSelect
                                        :model-value="selectedFrequencyId"
                                        class="w-full"
                                        @change="handleFrequencyChange"
                                    >
                                        <ElOption
                                            v-for="freq in selectableFrequencies"
                                            :key="freq.id"
                                            :label="`${freq.name} (${freq.days ?? 15} días · ${freq.employeeCount ?? 0} emp.)`"
                                            :value="freq.id"
                                        />
                                    </ElSelect>
                                </div>
                            </div>

                            <div class="grid grid-cols-3 gap-3">
                                <div>
                                    <label
                                        class="mb-1 block font-medium text-slate-700"
                                    >
                                        Fecha Inicio
                                    </label>
                                    <input
                                        v-model="startDate"
                                        type="date"
                                        class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs text-slate-800 focus:border-[#23c6c8] focus:outline-none"
                                        @change="handleStartDateChange"
                                    />
                                </div>
                                <div>
                                    <label
                                        class="mb-1 block font-medium text-slate-700"
                                    >
                                        Fecha Fin
                                    </label>
                                    <input
                                        v-model="endDate"
                                        type="date"
                                        class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs text-slate-800 focus:border-[#23c6c8] focus:outline-none"
                                    />
                                </div>
                                <div>
                                    <label
                                        class="mb-1 block font-medium text-slate-700"
                                    >
                                        Fecha de Pago
                                    </label>
                                    <input
                                        v-model="paymentDate"
                                        type="date"
                                        class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs text-slate-800 focus:border-[#23c6c8] focus:outline-none"
                                    />
                                </div>
                            </div>

                            <p
                                v-if="dateRangeError"
                                class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-medium text-rose-700"
                            >
                                {{ dateRangeError }}
                            </p>

                            <div class="grid grid-cols-2 gap-3 pt-2">
                                <div>
                                    <label
                                        class="mb-1 block font-medium text-slate-700"
                                    >
                                        Agrupamiento
                                    </label>
                                    <ElSelect v-model="groupBy" class="w-full">
                                        <ElOption
                                            label="Por Empleado"
                                            value="Empleado"
                                        />
                                        <ElOption
                                            label="Por Área / Departamento"
                                            value="Area"
                                        />
                                        <ElOption label="Todos" value="Todos" />
                                    </ElSelect>
                                </div>
                                <div>
                                    <label
                                        class="mb-1 block font-medium text-slate-700"
                                    >
                                        Ajuste Anual ISR
                                    </label>
                                    <ElSelect
                                        :model-value="
                                            annualTaxAdjustment ? '1' : '0'
                                        "
                                        class="w-full"
                                        @change="
                                            (val: string) =>
                                                (annualTaxAdjustment =
                                                    val === '1')
                                        "
                                    >
                                        <ElOption
                                            label="No aplicar ajuste anual"
                                            value="0"
                                        />
                                        <ElOption
                                            label="Sí, aplicar ajuste anual"
                                            value="1"
                                        />
                                    </ElSelect>
                                </div>
                            </div>

                            <!-- Resumen del periodo a generar -->
                            <div
                                class="space-y-2.5 rounded-xl border border-slate-200 bg-slate-50 p-4"
                            >
                                <h4
                                    class="flex items-center gap-1.5 text-xs font-semibold text-slate-800"
                                >
                                    <Calendar class="size-3.5 text-[#139b9e]" />
                                    Resumen del ciclo a procesar
                                </h4>
                                <div
                                    class="flex flex-wrap items-center gap-2 text-[11px]"
                                >
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-white px-2.5 py-0.5 font-semibold text-slate-700"
                                    >
                                        {{
                                            selectedFrequencyObj?.name ??
                                            'Quincenal'
                                        }}
                                        · {{ cycleDurationDays }} días
                                    </span>
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full border border-cyan-200 bg-cyan-50 px-2.5 py-0.5 font-semibold text-cyan-800"
                                    >
                                        <Users class="size-3" />
                                        {{
                                            selectedFrequencyObj?.employeeCount ??
                                            0
                                        }}
                                        colaborador(es) en esta periodicidad
                                    </span>
                                </div>
                                <p
                                    class="text-[11px] leading-relaxed text-slate-600"
                                >
                                    Se tomarán automáticamente las entradas y
                                    salidas del checador en este rango de fechas
                                    para calcular días trabajados, retardos,
                                    salidas anticipadas, horas extra y
                                    retenciones de ley (ISR e IMSS).
                                </p>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div
                            class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/50 px-6 py-4"
                        >
                            <button
                                type="button"
                                class="rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                                @click="emit('close')"
                            >
                                Cancelar
                            </button>
                            <button
                                type="button"
                                :disabled="Boolean(dateRangeError)"
                                class="inline-flex items-center gap-1.5 rounded-lg bg-[#23c6c8] px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-[#1eb0b2] focus:ring-2 focus:ring-[#23c6c8]/40 focus:outline-none disabled:opacity-50"
                                @click="handleSave"
                            >
                                <CheckCircle2 class="size-3.5" />
                                Crear y Calcular Pre-Nómina
                            </button>
                        </div>
                    </aside>
                </NexusViewTransition>
            </div>
        </Transition>
    </Teleport>
</template>
