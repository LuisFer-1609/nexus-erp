<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Calendar,
    Clock3,
    ExternalLink,
    Link2,
    LocateFixed,
    LogIn,
    LogOut,
    MapPin,
    RefreshCw,
    UserCheck,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import NexusBadge from '@/components/nexus/NexusBadge.vue';
import NexusEmptyState from '@/components/nexus/NexusEmptyState.vue';
import NexusPageHeader from '@/components/nexus/NexusPageHeader.vue';
import NexusTime from '@/components/nexus/NexusTime.vue';
import {
    index as checadasIndex,
    linkEmployee as checadasLinkEmployee,
    store as checadasStore,
} from '@/routes/checadas';
import { formatTimeOfDay } from '@/lib/timeOfDay';

type AttendanceMeta = {
    id: number;
    status: string;
    status_label: string;
    late_minutes: number;
    early_leave_minutes?: number;
    worked_seconds?: number;
    overtime_hours: number;
    expected_check_in: string | null;
    expected_check_out: string | null;
};

type TimeCheckRow = {
    id: number;
    is_entry: boolean;
    type_label: string;
    checked_at: string;
    date: string;
    time: string;
    latitude: number;
    longitude: number;
    accuracy_meters: number | null;
    within_margin: boolean;
    attendance: AttendanceMeta | null;
};

type LinkedEmployee = {
    id: number;
    code: string;
    name: string;
    area: string;
    position: string;
    todaySchedule: {
        is_rest_day: boolean;
        start: string | null;
        end: string | null;
    } | null;
};

type AvailableEmployee = {
    id: number;
    code: string;
    name: string;
    area: string;
    position: string;
};

type Account = {
    id: number;
    name: string;
    email: string;
    employee_id: number | null;
};

type GeoState = {
    latitude: number;
    longitude: number;
    accuracy: number;
    capturedAt: number;
};

const props = withDefaults(
    defineProps<{
        nextIsEntry: boolean;
        lastCheck: TimeCheckRow | null;
        checks: TimeCheckRow[];
        filters: { date: string };
        marginMeters?: number;
        linkedEmployee?: LinkedEmployee | null;
        canManageLinks?: boolean;
        availableEmployees?: AvailableEmployee[];
        accounts?: Account[];
    }>(),
    {
        marginMeters: 20,
        linkedEmployee: null,
        canManageLinks: false,
        availableEmployees: () => [],
        accounts: () => [],
    },
);

const nowClock = ref(new Date());
let clockTimer: ReturnType<typeof setInterval> | null = null;

const locating = ref(false);
const submitting = ref(false);
const linking = ref<number | null>(null);
const linkChoices = reactive<Record<number, number | ''>>(
    Object.fromEntries(
        props.accounts.map((account) => [
            account.id,
            account.employee_id ?? '',
        ]),
    ),
);

watch(
    () => props.accounts,
    (nextAccounts) => {
        nextAccounts.forEach((account) => {
            linkChoices[account.id] = account.employee_id ?? '';
        });
    },
    { deep: true },
);
const geoError = ref('');
const geo = ref<GeoState | null>(null);
const selectedDate = ref(props.filters.date || '');
const selectedCheck = ref<TimeCheckRow | null>(null);

const formattedTime = computed(() =>
    nowClock.value.toLocaleTimeString('es-MX', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hourCycle: 'h23',
    }),
);

const formattedDate = computed(() =>
    nowClock.value.toLocaleDateString('es-MX', {
        weekday: 'long',
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    }),
);

const isWithinMargin = computed(
    () => geo.value !== null && geo.value.accuracy <= props.marginMeters,
);

const googleMapsEmbedUrl = (lat: number, lng: number): string =>
    `https://maps.google.com/maps?q=${encodeURIComponent(`${lat},${lng}`)}&z=18&output=embed`;

const googleMapsLinkUrl = (lat: number, lng: number): string =>
    `https://www.google.com/maps?q=${encodeURIComponent(`${lat},${lng}`)}`;

const requestPosition = (): Promise<GeoState> =>
    new Promise((resolve, reject) => {
        if (typeof navigator === 'undefined' || !('geolocation' in navigator)) {
            reject(
                new Error(
                    'Tu navegador no soporta geolocalización para obtener tu ubicación exacta.',
                ),
            );
            return;
        }

        navigator.geolocation.getCurrentPosition(
            (position) => {
                resolve({
                    latitude: Number(position.coords.latitude.toFixed(7)),
                    longitude: Number(position.coords.longitude.toFixed(7)),
                    accuracy: Number(position.coords.accuracy.toFixed(2)),
                    capturedAt: Date.now(),
                });
            },
            (err) => {
                if (err.code === err.PERMISSION_DENIED) {
                    reject(
                        new Error(
                            'Permiso de ubicación denegado. Activa la ubicación en tu navegador para poder checar.',
                        ),
                    );
                } else if (err.code === err.POSITION_UNAVAILABLE) {
                    reject(
                        new Error(
                            'No se pudo determinar tu ubicación actual. Verifica que el GPS o ubicación del equipo esté activo.',
                        ),
                    );
                } else if (err.code === err.TIMEOUT) {
                    reject(
                        new Error(
                            'Se agotó el tiempo al obtener tu ubicación exacta. Intenta nuevamente.',
                        ),
                    );
                } else {
                    reject(
                        new Error(
                            'No fue posible obtener tus coordenadas actuales.',
                        ),
                    );
                }
            },
            {
                enableHighAccuracy: true,
                timeout: 15000,
                maximumAge: 0,
            },
        );
    });

const refreshLocation = async (): Promise<GeoState | null> => {
    locating.value = true;
    geoError.value = '';
    try {
        const position = await requestPosition();
        geo.value = position;
        return position;
    } catch (error) {
        geoError.value =
            error instanceof Error
                ? error.message
                : 'No se pudo obtener la ubicación.';
        return null;
    } finally {
        locating.value = false;
    }
};

const registerCheck = async (): Promise<void> => {
    if (submitting.value || locating.value) {
        return;
    }

    const position = await refreshLocation();
    if (!position) {
        return;
    }

    submitting.value = true;
    router.post(
        checadasStore.url(),
        {
            latitude: position.latitude,
            longitude: position.longitude,
            accuracy_meters: position.accuracy,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
};

const saveLink = (account: Account): void => {
    const choice = linkChoices[account.id] ?? '';
    linking.value = account.id;
    router.post(
        checadasLinkEmployee.url(),
        {
            user_id: account.id,
            employee_id: choice === '' ? null : Number(choice),
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                toast.error(
                    errors.employee_id ||
                        errors.user_id ||
                        'No se pudo actualizar el vínculo del empleado.',
                );
            },
            onFinish: () => {
                linking.value = null;
            },
        },
    );
};

const employeeLabel = (employee: AvailableEmployee): string =>
    `${employee.code ? `${employee.code} — ` : ''}${employee.name}`;

const applyDateFilter = (): void => {
    router.get(
        checadasIndex.url(
            selectedDate.value ? { query: { date: selectedDate.value } } : {},
        ),
        {},
        { preserveState: true, preserveScroll: true },
    );
};

const clearDateFilter = (): void => {
    selectedDate.value = '';
    router.get(
        checadasIndex.url(),
        {},
        { preserveState: true, preserveScroll: true },
    );
};

const openMapModal = (row: TimeCheckRow): void => {
    selectedCheck.value = row;
};

onMounted(() => {
    clockTimer = setInterval(() => {
        nowClock.value = new Date();
    }, 1000);
    void refreshLocation();
});

onBeforeUnmount(() => {
    if (clockTimer !== null) {
        clearInterval(clockTimer);
    }
});
</script>

<template>
    <div class="space-y-6">
        <Head title="Checadas" />

        <NexusPageHeader
            eyebrow="PRE-NÓMINA / Checadas"
            title="Checadas de entrada y salida"
            description="Registra tu entrada o salida con tus coordenadas exactas del navegador y sincroniza retardos y horas extra con Asistencias y Nexus IA."
        />

        <!-- Vínculo con empleado para asistencias, retardos, horas extra e IA -->
        <section
            class="flex flex-col justify-between gap-3 rounded-[12px] border border-slate-200/90 bg-white px-5 py-4 sm:flex-row sm:items-center"
        >
            <div class="flex items-start gap-3">
                <div
                    class="flex size-9 shrink-0 items-center justify-center rounded-lg"
                    :class="
                        linkedEmployee
                            ? 'bg-emerald-50 text-emerald-700'
                            : 'bg-amber-50 text-amber-700'
                    "
                >
                    <UserCheck
                        v-if="linkedEmployee"
                        class="size-4"
                        aria-hidden="true"
                    />
                    <Link2 v-else class="size-4" aria-hidden="true" />
                </div>
                <div class="space-y-0.5 text-xs">
                    <template v-if="linkedEmployee">
                        <p class="font-semibold text-slate-900">
                            Empleado vinculado: {{ linkedEmployee.name }}
                            <span
                                v-if="linkedEmployee.code"
                                class="font-mono text-[11px] font-normal text-slate-500"
                            >
                                ({{ linkedEmployee.code }})
                            </span>
                        </p>
                        <p class="text-slate-500">
                            {{ linkedEmployee.area }} ·
                            {{ linkedEmployee.position }}
                            <template v-if="linkedEmployee.todaySchedule">
                                · Horario hoy:
                                {{
                                    linkedEmployee.todaySchedule.is_rest_day
                                        ? 'Descanso'
                                        : [
                                              linkedEmployee.todaySchedule
                                                  .start,
                                              linkedEmployee.todaySchedule.end,
                                          ]
                                              .map((time) =>
                                                  time
                                                      ? formatTimeOfDay(time)
                                                      : '—',
                                              )
                                              .join(' a ')
                                }}
                            </template>
                        </p>
                    </template>
                    <template v-else>
                        <p class="font-semibold text-slate-900">
                            Tu cuenta no está vinculada a un empleado
                        </p>
                        <p class="text-slate-500">
                            No puedes checar todavía. Pide a Recursos Humanos o
                            al administrador que vinculen tu cuenta con tu
                            empleado.
                        </p>
                    </template>
                </div>
            </div>
        </section>

        <!-- Vínculo de cuentas con empleados: solo Administrador o Recursos Humanos -->
        <section
            v-if="canManageLinks"
            class="space-y-3 rounded-[12px] border border-slate-200/90 bg-white px-5 py-4"
        >
            <div>
                <p class="text-sm font-semibold text-slate-900">
                    Vincular cuentas con empleados
                </p>
                <p class="text-xs text-slate-500">
                    Solo las cuentas vinculadas pueden checar. Sus checadas se
                    registran en Asistencias con retardos y horas extra.
                </p>
            </div>
            <p v-if="accounts.length === 0" class="text-xs text-slate-500">
                No hay cuentas en tu empresa.
            </p>
            <p
                v-else-if="availableEmployees.length === 0"
                class="text-xs text-slate-500"
            >
                Aún no hay empleados activos. Dalos de alta en Pre-nómina →
                Empleados.
            </p>
            <ul v-else class="divide-y divide-slate-100">
                <li
                    v-for="account in accounts"
                    :key="account.id"
                    class="flex flex-wrap items-center justify-between gap-3 py-2.5"
                >
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-slate-900">
                            {{ account.name }}
                        </p>
                        <p class="truncate text-xs text-slate-500">
                            {{ account.email }}
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <select
                            v-model="linkChoices[account.id]"
                            :aria-label="`Empleado de ${account.name}`"
                            class="h-9 min-w-[220px] rounded-lg border border-slate-200 bg-white px-3 text-xs text-slate-700 outline-none focus:border-[#23c6c8]"
                        >
                            <option value="">Sin vincular</option>
                            <option
                                v-for="emp in availableEmployees"
                                :key="emp.id"
                                :value="emp.id"
                            >
                                {{ employeeLabel(emp) }}
                            </option>
                        </select>
                        <button
                            type="button"
                            :disabled="
                                linking !== null ||
                                (linkChoices[account.id] ?? '') ===
                                    (account.employee_id ?? '')
                            "
                            class="h-9 rounded-lg bg-[#0a161e] px-3 text-xs font-semibold text-white hover:bg-[#162732] disabled:opacity-40"
                            @click="saveLink(account)"
                        >
                            {{
                                linking === account.id
                                    ? 'Guardando...'
                                    : 'Guardar'
                            }}
                        </button>
                    </div>
                </li>
            </ul>
        </section>

        <!-- Tarjeta principal de checada + ubicación actual -->
        <section class="grid gap-5 lg:grid-cols-[1.25fr_1fr]">
            <div
                class="flex flex-col justify-between gap-5 rounded-[12px] border border-slate-200/90 bg-white p-6"
            >
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p
                            class="text-xs font-semibold tracking-wider text-slate-500 uppercase"
                        >
                            Hora actual
                        </p>
                        <p
                            class="mt-1 text-[32px] font-semibold tracking-tight text-slate-900 tabular-nums"
                        >
                            <NexusTime :time="formattedTime" />
                        </p>
                        <p class="mt-0.5 text-xs text-slate-500 capitalize">
                            {{ formattedDate }}
                        </p>
                    </div>

                    <NexusBadge
                        :label="
                            nextIsEntry
                                ? 'Siguiente checada: Entrada'
                                : 'Siguiente checada: Salida'
                        "
                        :tone="nextIsEntry ? 'green' : 'amber'"
                    />
                </div>

                <div
                    class="rounded-lg border border-slate-200/80 bg-slate-50 px-4 py-3 text-xs text-slate-600"
                >
                    <template v-if="lastCheck">
                        Último registro detectado:
                        <strong class="font-semibold text-slate-900">{{
                            lastCheck.type_label
                        }}</strong>
                        el {{ lastCheck.date }} a las
                        {{ formatTimeOfDay(lastCheck.time) }}. Al checar ahora
                        se registrará automáticamente como
                        <strong class="font-semibold text-slate-900">{{
                            nextIsEntry ? 'Entrada' : 'Salida'
                        }}</strong
                        >.
                    </template>
                    <template v-else>
                        No tienes checadas previas registradas. Tu primera
                        checada se marcará automáticamente como
                        <strong class="font-semibold text-slate-900"
                            >Entrada</strong
                        >.
                    </template>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <button
                        type="button"
                        :disabled="locating || submitting || !linkedEmployee"
                        class="inline-flex h-11 items-center gap-2 rounded-lg px-5 text-xs font-semibold text-white shadow-sm transition focus-visible:outline-2 focus-visible:outline-[#23c6c8] disabled:cursor-not-allowed disabled:opacity-60"
                        :class="
                            nextIsEntry
                                ? 'bg-[#23c6c8] hover:bg-[#1bb2b4]'
                                : 'bg-[#0a161e] hover:bg-[#162732]'
                        "
                        @click="registerCheck"
                    >
                        <LogIn
                            v-if="nextIsEntry"
                            class="size-4"
                            aria-hidden="true"
                        />
                        <LogOut v-else class="size-4" aria-hidden="true" />
                        <span>
                            {{
                                !linkedEmployee
                                    ? 'Sin empleado vinculado'
                                    : locating
                                      ? 'Obteniendo ubicación exacta...'
                                      : submitting
                                        ? 'Registrando checada...'
                                        : nextIsEntry
                                          ? 'Checar entrada'
                                          : 'Checar salida'
                            }}
                        </span>
                    </button>

                    <button
                        type="button"
                        :disabled="locating || submitting"
                        class="inline-flex h-11 items-center gap-2 rounded-lg border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
                        @click="refreshLocation"
                    >
                        <RefreshCw
                            class="size-3.5"
                            :class="locating ? 'animate-spin' : ''"
                            aria-hidden="true"
                        />
                        Actualizar ubicación
                    </button>
                </div>
            </div>

            <!-- Estado de ubicación real -->
            <div
                class="flex flex-col justify-between gap-4 rounded-[12px] border border-slate-200/90 bg-white p-6"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <div
                            class="flex size-9 items-center justify-center rounded-lg bg-cyan-50 text-[#139b9e]"
                        >
                            <LocateFixed class="size-4" aria-hidden="true" />
                        </div>
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">
                                Ubicación actual del dispositivo
                            </h2>
                            <p class="text-xs text-slate-500">
                                Coordenadas reales obtenidas del navegador
                            </p>
                        </div>
                    </div>
                </div>

                <div
                    v-if="geoError"
                    class="flex items-start gap-2.5 rounded-lg border border-red-200 bg-red-50 px-3.5 py-3 text-xs text-red-700"
                >
                    <AlertTriangle class="mt-0.5 size-4 shrink-0" />
                    <span>{{ geoError }}</span>
                </div>

                <div v-else-if="geo" class="space-y-3">
                    <div class="grid grid-cols-2 gap-3">
                        <div
                            class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5"
                        >
                            <p class="text-[11px] font-medium text-slate-500">
                                Latitud
                            </p>
                            <p
                                class="mt-0.5 font-mono text-xs font-semibold text-slate-900 tabular-nums"
                            >
                                {{ geo.latitude }}
                            </p>
                        </div>
                        <div
                            class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5"
                        >
                            <p class="text-[11px] font-medium text-slate-500">
                                Longitud
                            </p>
                            <p
                                class="mt-0.5 font-mono text-xs font-semibold text-slate-900 tabular-nums"
                            >
                                {{ geo.longitude }}
                            </p>
                        </div>
                    </div>

                    <div
                        class="flex items-center justify-between gap-2 rounded-lg border px-3.5 py-2.5 text-xs"
                        :class="
                            isWithinMargin
                                ? 'border-emerald-200 bg-emerald-50/70 text-emerald-800'
                                : 'border-amber-200 bg-amber-50/80 text-amber-800'
                        "
                    >
                        <div class="flex items-center gap-2">
                            <MapPin class="size-4 shrink-0" />
                            <span>
                                Precisión reportada:
                                <strong class="tabular-nums"
                                    >±{{ geo.accuracy }} m</strong
                                >
                            </span>
                        </div>
                        <NexusBadge
                            :label="
                                isWithinMargin
                                    ? `≤ ${marginMeters} m`
                                    : `> ${marginMeters} m`
                            "
                            :tone="isWithinMargin ? 'green' : 'amber'"
                        />
                    </div>

                    <p
                        v-if="!isWithinMargin"
                        class="text-[11px] leading-relaxed text-amber-700"
                    >
                        Tu navegador reporta un margen mayor a
                        {{ marginMeters }} m (habitual en equipos sin GPS
                        dedicado). Puedes reintentar ubicación o checar con tus
                        coordenadas actuales.
                    </p>
                </div>

                <div
                    v-else
                    class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-5 text-center text-xs text-slate-500"
                >
                    Solicitando coordenadas al navegador...
                </div>

                <a
                    v-if="geo"
                    :href="googleMapsLinkUrl(geo.latitude, geo.longitude)"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#139b9e] hover:underline"
                >
                    <ExternalLink class="size-3.5" />
                    Ver ubicación actual en Google Maps
                </a>
            </div>
        </section>

        <!-- Historial de checadas y salidas -->
        <section
            class="overflow-hidden rounded-[12px] border border-slate-200/90 bg-white"
        >
            <div
                class="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">
                        Historial de entradas y salidas
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Haz clic en cualquier checada para ver el pin exacto en
                        Google Maps.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <label class="relative flex items-center">
                        <Calendar
                            class="pointer-events-none absolute left-3 size-3.5 text-slate-400"
                            aria-hidden="true"
                        />
                        <input
                            v-model="selectedDate"
                            type="date"
                            aria-label="Filtrar por día"
                            class="h-9 rounded-lg border border-slate-200 bg-slate-50 pr-3 pl-8 text-xs text-slate-700 outline-none focus:border-[#23c6c8] focus:bg-white"
                            @change="applyDateFilter"
                        />
                    </label>
                    <button
                        v-if="selectedDate"
                        type="button"
                        class="h-9 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-600 hover:bg-slate-50"
                        @click="clearDateFilter"
                    >
                        Ver todos
                    </button>
                </div>
            </div>

            <div v-if="checks.length === 0" class="p-6">
                <NexusEmptyState
                    description="No hay checadas registradas para mostrar."
                />
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[860px] text-left">
                    <thead
                        class="bg-slate-50 text-xs font-semibold tracking-[0.05em] text-slate-500 uppercase"
                    >
                        <tr>
                            <th class="px-5 py-3">Tipo</th>
                            <th class="px-4 py-3">Día</th>
                            <th class="px-4 py-3">Hora</th>
                            <th class="px-4 py-3">Asistencia / tiempo</th>
                            <th class="px-4 py-3">Coordenadas</th>
                            <th class="px-4 py-3">Precisión</th>
                            <th class="px-5 py-3 text-right">Ubicación</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr
                            v-for="row in checks"
                            :key="row.id"
                            tabindex="0"
                            class="cursor-pointer transition-colors hover:bg-cyan-50/40 focus:bg-cyan-50/50 focus:outline-none"
                            @click="openMapModal(row)"
                            @keydown.enter.prevent="openMapModal(row)"
                            @keydown.space.prevent="openMapModal(row)"
                        >
                            <td class="px-5 py-3.5">
                                <NexusBadge
                                    :label="row.type_label"
                                    :tone="row.is_entry ? 'green' : 'amber'"
                                />
                            </td>
                            <td
                                class="px-4 py-3.5 text-xs font-medium text-slate-800 tabular-nums"
                            >
                                {{ row.date }}
                            </td>
                            <td
                                class="px-4 py-3.5 text-xs font-semibold text-slate-900 tabular-nums"
                            >
                                <span class="inline-flex items-center gap-1.5">
                                    <Clock3
                                        class="size-3.5 text-slate-400"
                                        aria-hidden="true"
                                    />
                                    <NexusTime :time="row.time" />
                                </span>
                            </td>
                            <td class="px-4 py-3.5 text-xs">
                                <div
                                    v-if="row.attendance"
                                    class="flex flex-wrap items-center gap-1.5"
                                >
                                    <NexusBadge
                                        v-if="
                                            row.is_entry &&
                                            row.attendance.late_minutes > 0
                                        "
                                        :label="`Retardo +${row.attendance.late_minutes} min`"
                                        tone="amber"
                                    />
                                    <NexusBadge
                                        v-else-if="
                                            !row.is_entry &&
                                            row.attendance.overtime_hours > 0
                                        "
                                        :label="`+${row.attendance.overtime_hours} h extra`"
                                        tone="cyan"
                                    />
                                    <NexusBadge
                                        v-else-if="
                                            !row.is_entry &&
                                            (row.attendance
                                                .early_leave_minutes ?? 0) > 0
                                        "
                                        :label="`Salida anticipada -${row.attendance.early_leave_minutes} min`"
                                        tone="amber"
                                    />
                                    <NexusBadge
                                        v-else
                                        :label="row.attendance.status_label"
                                        :tone="
                                            [
                                                'late',
                                                'early_leave',
                                                'out_of_shift',
                                            ].includes(row.attendance.status)
                                                ? 'amber'
                                                : row.attendance.status ===
                                                    'day_off'
                                                  ? 'slate'
                                                  : 'green'
                                        "
                                    />
                                </div>
                                <span v-else class="text-slate-400"
                                    >Sin vincular</span
                                >
                            </td>
                            <td
                                class="px-4 py-3.5 font-mono text-xs text-slate-600 tabular-nums"
                            >
                                {{ row.latitude.toFixed(6) }},
                                {{ row.longitude.toFixed(6) }}
                            </td>
                            <td class="px-4 py-3.5 text-xs">
                                <NexusBadge
                                    v-if="row.accuracy_meters !== null"
                                    :label="`±${row.accuracy_meters} m`"
                                    :tone="row.within_margin ? 'cyan' : 'amber'"
                                />
                                <span v-else class="text-slate-400">—</span>
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <span
                                    class="inline-flex items-center gap-1 text-xs font-semibold text-[#139b9e]"
                                >
                                    <MapPin class="size-3.5" />
                                    Ver mapa
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Modal Google Maps del lugar donde checó -->
        <Teleport to="body">
            <div
                v-if="selectedCheck"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/40 px-4 py-6 backdrop-blur-[2px]"
                @click.self="selectedCheck = null"
            >
                <section
                    role="dialog"
                    aria-modal="true"
                    class="flex w-full max-w-2xl flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xl"
                >
                    <div
                        class="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-4"
                    >
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <NexusBadge
                                    :label="selectedCheck.type_label"
                                    :tone="
                                        selectedCheck.is_entry
                                            ? 'green'
                                            : 'amber'
                                    "
                                />
                                <NexusBadge
                                    v-if="
                                        selectedCheck.attendance &&
                                        selectedCheck.is_entry &&
                                        selectedCheck.attendance.late_minutes >
                                            0
                                    "
                                    :label="`Retardo +${selectedCheck.attendance.late_minutes} min`"
                                    tone="amber"
                                />
                                <NexusBadge
                                    v-if="
                                        selectedCheck.attendance &&
                                        !selectedCheck.is_entry &&
                                        selectedCheck.attendance
                                            .overtime_hours > 0
                                    "
                                    :label="`+${selectedCheck.attendance.overtime_hours} h extra`"
                                    tone="cyan"
                                />
                                <span
                                    class="text-xs font-medium text-slate-500 tabular-nums"
                                >
                                    {{ selectedCheck.date }} ·
                                    {{ formatTimeOfDay(selectedCheck.time) }}
                                </span>
                            </div>
                            <h3 class="text-base font-semibold text-slate-900">
                                Ubicación registrada de la checada
                            </h3>
                            <p
                                class="font-mono text-xs text-slate-500 tabular-nums"
                            >
                                {{ selectedCheck.latitude }},
                                {{ selectedCheck.longitude }}
                                <span
                                    v-if="
                                        selectedCheck.accuracy_meters !== null
                                    "
                                >
                                    · Precisión: ±{{
                                        selectedCheck.accuracy_meters
                                    }}
                                    m
                                </span>
                            </p>
                        </div>
                        <button
                            type="button"
                            class="inline-flex size-8 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                            aria-label="Cerrar mapa"
                            @click="selectedCheck = null"
                        >
                            <X class="size-4" />
                        </button>
                    </div>

                    <div class="bg-slate-100">
                        <iframe
                            title="Ubicación en Google Maps"
                            :src="
                                googleMapsEmbedUrl(
                                    selectedCheck.latitude,
                                    selectedCheck.longitude,
                                )
                            "
                            class="h-[360px] w-full border-0"
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"
                        />
                    </div>

                    <div
                        class="flex items-center justify-between gap-3 border-t border-slate-100 px-6 py-4"
                    >
                        <a
                            :href="
                                googleMapsLinkUrl(
                                    selectedCheck.latitude,
                                    selectedCheck.longitude,
                                )
                            "
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#139b9e] hover:underline"
                        >
                            <ExternalLink class="size-3.5" />
                            Abrir en Google Maps
                        </a>
                        <button
                            type="button"
                            class="h-10 rounded-lg bg-[#0a161e] px-4 text-xs font-semibold text-white hover:bg-[#162732]"
                            @click="selectedCheck = null"
                        >
                            Cerrar
                        </button>
                    </div>
                </section>
            </div>
        </Teleport>
    </div>
</template>
