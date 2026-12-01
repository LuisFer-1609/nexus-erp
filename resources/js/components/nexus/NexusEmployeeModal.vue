<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { KeyRound, Sparkles, UserPlus, X } from '@lucide/vue';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import NexusViewTransition from '@/components/nexus/NexusViewTransition.vue';
import { buildAutoCompanyEmail } from '@/lib/credentialsExport';
import {
    store as storeEmpleado,
    update as updateEmpleado,
} from '@/routes/pre-nomina/empleados';

export type EmployeeCatalogs = {
    areas: Array<{ id: number; code: string; name: string }>;
    positions: Array<{
        id: number;
        area_id: number | null;
        code: string;
        name: string;
    }>;
    nationalities: Array<{
        id: number;
        nationality: string;
        c_pais: string | null;
        country: string | null;
    }>;
    frequencies: Array<{
        id: number;
        code: string;
        name: string;
        days: number;
    }>;
    roles: Array<{ id: number; name: string }>;
};

export type ActiveCompanyMeta = {
    id: number;
    name: string;
    rfc: string;
};

export type EditableEmployee = {
    id: number;
    code: string;
    first_name: string;
    last_name: string;
    phone: string;
    sex: string;
    curp: string;
    ssn: string;
    hire_date: string;
    daily_salary: number;
    overtime_rate: number | null;
    linked_account_email?: string | null;
    nationality_id: number;
    area_id: number;
    position_id: number;
    payroll_frequency_id: number;
    role_id: number;
    raw_status: string;
};

const props = withDefaults(
    defineProps<{
        open: boolean;
        employee: EditableEmployee | null;
        catalogs: EmployeeCatalogs;
        company?: ActiveCompanyMeta | null;
    }>(),
    {
        company: null,
    },
);

const emit = defineEmits<{
    close: [];
}>();

const defaultNationalityId = (): number | '' => {
    const mex = props.catalogs.nationalities.find(
        (n) => n.c_pais === 'MEX' || n.nationality.toLowerCase() === 'mexicana',
    );

    return mex?.id ?? props.catalogs.nationalities[0]?.id ?? '';
};

const defaultFrequencyId = (): number | '' => {
    const quincenal = props.catalogs.frequencies.find(
        (f) => f.code === 'quincenal',
    );

    return quincenal?.id ?? props.catalogs.frequencies[0]?.id ?? '';
};

const defaultRoleId = (): number => {
    const general = props.catalogs.roles.find(
        (r) => r.name.toLowerCase() === 'general',
    );

    return general?.id ?? props.catalogs.roles[0]?.id ?? 4;
};

const form = useForm({
    first_name: '',
    last_name: '',
    phone: '',
    code: '',
    sex: '',
    curp: '',
    ssn: '',
    hire_date: new Date().toISOString().slice(0, 10),
    daily_salary: 500 as number | string,
    overtime_rate: '' as number | string,
    nationality_id: '' as number | '',
    area_id: '' as number | '',
    position_id: '' as number | '',
    payroll_frequency_id: '' as number | '',
    role_id: 4,
    status: 'activo',
    create_account: false,
    email_company_name: '',
    account_email: '',
    account_auto_email: true,
    account_role_id: 4,
});

const availablePositions = computed(() => {
    if (!form.area_id) {
        return props.catalogs.positions;
    }

    const areaMatches = props.catalogs.positions.filter(
        (p) => p.area_id === Number(form.area_id) || p.area_id === null,
    );

    return areaMatches.length > 0 ? areaMatches : props.catalogs.positions;
});

const selectedPositionName = computed(() => {
    const pos = props.catalogs.positions.find(
        (p) => p.id === Number(form.position_id),
    );

    return pos?.name ?? '';
});

const numericDailySalary = computed(() => {
    const val = Number(form.daily_salary);

    return Number.isFinite(val) && val > 0 ? val : 0;
});

const suggestedOvertimeRate = computed(() =>
    numericDailySalary.value > 0
        ? ((numericDailySalary.value / 8) * 2).toFixed(2)
        : '125.00',
);

const estimatedMonthlySalary = computed(() =>
    numericDailySalary.value > 0
        ? (numericDailySalary.value * 30).toLocaleString('es-MX', {
              minimumFractionDigits: 2,
              maximumFractionDigits: 2,
          })
        : '0.00',
);

const generatedAccountEmail = computed(() =>
    buildAutoCompanyEmail(
        form.first_name,
        selectedPositionName.value,
        form.email_company_name || props.company?.name || 'empresa',
    ),
);

const canCreateAccount = computed(
    () => !props.employee || !props.employee.linked_account_email,
);

watch(
    () => form.role_id,
    (nextRoleId) => {
        if (nextRoleId) {
            form.account_role_id = Number(nextRoleId);
        }
    },
);

watch(
    () => form.account_role_id,
    (nextAccountRoleId) => {
        if (nextAccountRoleId) {
            form.role_id = Number(nextAccountRoleId);
        }
    },
);

watch(
    [
        () => form.account_auto_email,
        () => form.first_name,
        () => selectedPositionName.value,
        () => form.email_company_name,
    ],
    () => {
        if (form.account_auto_email) {
            form.account_email = generatedAccountEmail.value;
        }
    },
);

watch(
    () => [props.open, props.employee] as const,
    ([isOpen, emp]) => {
        if (!isOpen) {
            return;
        }
        form.clearErrors();
        const companyName = props.company?.name ?? '';

        if (emp) {
            form.first_name = emp.first_name;
            form.last_name = emp.last_name;
            form.phone = emp.phone;
            form.code = emp.code;
            form.sex = emp.sex;
            form.curp = emp.curp;
            form.ssn = emp.ssn;
            form.hire_date =
                emp.hire_date || new Date().toISOString().slice(0, 10);
            form.daily_salary = emp.daily_salary ?? 500;
            form.overtime_rate =
                emp.overtime_rate !== null && emp.overtime_rate !== undefined
                    ? emp.overtime_rate
                    : '';
            form.nationality_id = emp.nationality_id;
            form.area_id = emp.area_id;
            form.position_id = emp.position_id;
            form.payroll_frequency_id = emp.payroll_frequency_id;
            form.role_id = emp.role_id || defaultRoleId();
            form.status = emp.raw_status || 'activo';
            form.create_account = false;
            form.email_company_name = companyName;
            form.account_auto_email = true;
            form.account_role_id = emp.role_id || defaultRoleId();
            form.account_email = buildAutoCompanyEmail(
                emp.first_name,
                selectedPositionName.value,
                companyName || 'empresa',
            );
        } else {
            form.first_name = '';
            form.last_name = '';
            form.phone = '';
            form.code = '';
            form.sex = '';
            form.curp = '';
            form.ssn = '';
            form.hire_date = new Date().toISOString().slice(0, 10);
            form.daily_salary = 500;
            form.overtime_rate = '';
            form.nationality_id = defaultNationalityId();
            form.area_id = props.catalogs.areas[0]?.id ?? '';
            const firstPos = props.catalogs.positions.find(
                (p) => p.area_id === Number(form.area_id) || p.area_id === null,
            );
            form.position_id =
                firstPos?.id ?? props.catalogs.positions[0]?.id ?? '';
            form.payroll_frequency_id = defaultFrequencyId();
            form.role_id = defaultRoleId();
            form.status = 'activo';
            form.create_account = false;
            form.email_company_name = companyName;
            form.account_auto_email = true;
            form.account_role_id = defaultRoleId();
            form.account_email = '';
        }
    },
);

const handleAreaChange = (): void => {
    if (
        !availablePositions.value.some((p) => p.id === Number(form.position_id))
    ) {
        form.position_id = availablePositions.value[0]?.id ?? '';
    }
};

const pickRandom = <T>(items: readonly T[]): T =>
    items[Math.floor(Math.random() * items.length)];

const randomDigits = (length: number): string =>
    Array.from({ length }, () => Math.floor(Math.random() * 10)).join('');

const randomLetters = (
    length: number,
    alphabet = 'BCDFGHJKLMNPQRSTVWXYZ',
): string => Array.from({ length }, () => pickRandom([...alphabet])).join('');

const fillDummyData = (): void => {
    const sexo = pickRandom(['Femenino', 'Masculino'] as const);
    const nombres =
        sexo === 'Femenino'
            ? ['María', 'Ana', 'Lucía', 'Fernanda', 'Sofía']
            : ['Juan', 'Carlos', 'Luis', 'Miguel', 'Jorge'];
    const apellidos = [
        'García',
        'Hernández',
        'López',
        'Martínez',
        'Ramírez',
        'Torres',
        'Flores',
    ];
    const nombre = pickRandom(nombres);
    const apPaterno = pickRandom(apellidos);
    const apMaterno = pickRandom(apellidos);
    const nacimiento = new Date(
        1985 + Math.floor(Math.random() * 15),
        Math.floor(Math.random() * 12),
        1 + Math.floor(Math.random() * 28),
    );
    const yy = String(nacimiento.getFullYear()).slice(2);
    const mm = String(nacimiento.getMonth() + 1).padStart(2, '0');
    const dd = String(nacimiento.getDate()).padStart(2, '0');

    form.first_name = nombre;
    form.last_name = `${apPaterno} ${apMaterno}`;
    form.phone = `871${randomDigits(7)}`;
    form.sex = sexo;
    form.curp =
        `${apPaterno[0]}${randomLetters(1, 'AEIOU')}${apMaterno[0]}${nombre[0]}${yy}${mm}${dd}${sexo === 'Femenino' ? 'M' : 'H'}NL${randomLetters(3)}${randomDigits(2)}`.toUpperCase();
    form.ssn = randomDigits(11);
    form.hire_date = new Date().toISOString().slice(0, 10);

    const area = props.catalogs.areas.length
        ? pickRandom(props.catalogs.areas)
        : undefined;
    const positionsOfArea = props.catalogs.positions.filter(
        (p) => p.area_id === area?.id,
    );
    const positionPool = positionsOfArea.length
        ? positionsOfArea
        : props.catalogs.positions;

    form.area_id = area?.id ?? '';
    form.position_id = positionPool.length ? pickRandom(positionPool).id : '';
    form.payroll_frequency_id = props.catalogs.frequencies.length
        ? pickRandom(props.catalogs.frequencies).id
        : '';
};

const submit = (): void => {
    const payload = {
        ...form.data(),
        curp: form.curp.trim().toUpperCase(),
        code: form.code.trim().toUpperCase(),
        daily_salary:
            form.daily_salary === '' ? null : Number(form.daily_salary),
        overtime_rate:
            form.overtime_rate === '' || Number(form.overtime_rate) <= 0
                ? null
                : Number(form.overtime_rate),
        account_email: form.account_auto_email ? '' : form.account_email.trim(),
    };

    form.transform(() => payload);

    if (props.employee) {
        form.put(updateEmpleado.url(props.employee.id), {
            preserveScroll: true,
            onSuccess: () => emit('close'),
        });
    } else {
        form.post(storeEmpleado.url(), {
            preserveScroll: true,
            onSuccess: () => emit('close'),
        });
    }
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
                        role="dialog"
                        aria-modal="true"
                        class="flex h-full w-full max-w-xl flex-col border-l border-slate-200 bg-white shadow-2xl"
                    >
                        <div
                            class="flex items-center justify-between border-b border-slate-100 px-6 py-5"
                        >
                            <div class="flex items-center gap-3">
                                <div
                                    class="flex size-9 items-center justify-center rounded-lg bg-cyan-50 text-[#139b9e]"
                                >
                                    <UserPlus class="size-4" />
                                </div>
                                <div>
                                    <h3
                                        class="text-sm font-semibold text-slate-900"
                                    >
                                        {{
                                            employee
                                                ? 'Editar empleado'
                                                : 'Nuevo empleado'
                                        }}
                                    </h3>
                                    <p class="text-xs text-slate-500">
                                        Datos personales, sueldo y cuenta de
                                        acceso vinculada
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                class="inline-flex size-8 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                                aria-label="Cerrar"
                                @click="emit('close')"
                            >
                                <X class="size-4" />
                            </button>
                        </div>

                        <form
                            class="flex min-h-0 flex-1 flex-col"
                            @submit.prevent="submit"
                        >
                            <div
                                class="flex-1 space-y-6 overflow-y-auto px-6 py-5"
                            >
                                <div class="space-y-4">
                                    <p
                                        class="text-[11px] font-semibold tracking-wider text-slate-500 uppercase"
                                    >
                                        Datos personales
                                    </p>
                                    <div class="grid gap-4 sm:grid-cols-2">
                                        <div>
                                            <label
                                                class="block text-xs font-semibold text-slate-700"
                                                >Nombre
                                                <span class="text-red-600"
                                                    >*</span
                                                >
                                                <input
                                                    v-model="form.first_name"
                                                    type="text"
                                                    required
                                                    maxlength="100"
                                                    class="mt-1.5 block h-10 w-full rounded-lg border border-slate-200 px-3 text-sm font-normal outline-none focus:border-[#23c6c8]"
                                                />
                                            </label>
                                            <InputError
                                                class="mt-1"
                                                :message="
                                                    form.errors.first_name
                                                "
                                            />
                                        </div>

                                        <div>
                                            <label
                                                class="block text-xs font-semibold text-slate-700"
                                                >Apellidos
                                                <span class="text-red-600"
                                                    >*</span
                                                >
                                                <input
                                                    v-model="form.last_name"
                                                    type="text"
                                                    required
                                                    maxlength="150"
                                                    class="mt-1.5 block h-10 w-full rounded-lg border border-slate-200 px-3 text-sm font-normal outline-none focus:border-[#23c6c8]"
                                                />
                                            </label>
                                            <InputError
                                                class="mt-1"
                                                :message="form.errors.last_name"
                                            />
                                        </div>

                                        <div>
                                            <label
                                                class="block text-xs font-semibold text-slate-700"
                                                >Teléfono
                                                <input
                                                    v-model="form.phone"
                                                    type="text"
                                                    maxlength="20"
                                                    placeholder="Ej. 8711234567"
                                                    class="mt-1.5 block h-10 w-full rounded-lg border border-slate-200 px-3 text-sm font-normal outline-none focus:border-[#23c6c8]"
                                                />
                                            </label>
                                            <InputError
                                                class="mt-1"
                                                :message="form.errors.phone"
                                            />
                                        </div>

                                        <div>
                                            <label
                                                class="block text-xs font-semibold text-slate-700"
                                                >Sexo
                                                <select
                                                    v-model="form.sex"
                                                    class="mt-1.5 block h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm font-normal outline-none focus:border-[#23c6c8]"
                                                >
                                                    <option value="">
                                                        Seleccionar...
                                                    </option>
                                                    <option value="Femenino">
                                                        Femenino
                                                    </option>
                                                    <option value="Masculino">
                                                        Masculino
                                                    </option>
                                                    <option value="Otro">
                                                        Otro
                                                    </option>
                                                </select>
                                            </label>
                                            <InputError
                                                class="mt-1"
                                                :message="form.errors.sex"
                                            />
                                        </div>

                                        <div>
                                            <label
                                                class="block text-xs font-semibold text-slate-700"
                                                >CURP
                                                <input
                                                    v-model="form.curp"
                                                    type="text"
                                                    maxlength="18"
                                                    placeholder="18 caracteres"
                                                    class="mt-1.5 block h-10 w-full rounded-lg border border-slate-200 px-3 font-mono text-sm font-normal uppercase outline-none focus:border-[#23c6c8]"
                                                />
                                            </label>
                                            <InputError
                                                class="mt-1"
                                                :message="form.errors.curp"
                                            />
                                        </div>

                                        <div>
                                            <label
                                                class="block text-xs font-semibold text-slate-700"
                                                >Número de Seguro Social (NSS)
                                                <input
                                                    v-model="form.ssn"
                                                    type="text"
                                                    maxlength="11"
                                                    placeholder="Hasta 11 dígitos"
                                                    class="mt-1.5 block h-10 w-full rounded-lg border border-slate-200 px-3 font-mono text-sm font-normal outline-none focus:border-[#23c6c8]"
                                                />
                                            </label>
                                            <InputError
                                                class="mt-1"
                                                :message="form.errors.ssn"
                                            />
                                        </div>

                                        <div class="sm:col-span-2">
                                            <label
                                                class="block text-xs font-semibold text-slate-700"
                                                >Nacionalidad
                                                <span class="text-red-600"
                                                    >*</span
                                                >
                                                <select
                                                    v-model="
                                                        form.nationality_id
                                                    "
                                                    required
                                                    class="mt-1.5 block h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm font-normal outline-none focus:border-[#23c6c8]"
                                                >
                                                    <option
                                                        v-for="nat in catalogs.nationalities"
                                                        :key="nat.id"
                                                        :value="nat.id"
                                                    >
                                                        {{ nat.nationality }}
                                                        {{
                                                            nat.country
                                                                ? `(${nat.country})`
                                                                : ''
                                                        }}
                                                    </option>
                                                </select>
                                            </label>
                                            <InputError
                                                class="mt-1"
                                                :message="
                                                    form.errors.nationality_id
                                                "
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div
                                    class="space-y-4 border-t border-slate-100 pt-5"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-wider text-slate-500 uppercase"
                                    >
                                        Datos laborales, sueldo y nómina
                                    </p>
                                    <div class="grid gap-4 sm:grid-cols-2">
                                        <div>
                                            <label
                                                class="block text-xs font-semibold text-slate-700"
                                                >Clave de empleado
                                                <input
                                                    v-model="form.code"
                                                    type="text"
                                                    maxlength="50"
                                                    placeholder="Auto (ej. EMP-001)"
                                                    class="mt-1.5 block h-10 w-full rounded-lg border border-slate-200 px-3 font-mono text-sm font-normal uppercase outline-none focus:border-[#23c6c8]"
                                                />
                                            </label>
                                            <InputError
                                                class="mt-1"
                                                :message="form.errors.code"
                                            />
                                        </div>

                                        <div>
                                            <label
                                                class="block text-xs font-semibold text-slate-700"
                                                >Fecha de ingreso
                                                <span class="text-red-600"
                                                    >*</span
                                                >
                                                <input
                                                    v-model="form.hire_date"
                                                    type="date"
                                                    required
                                                    class="mt-1.5 block h-10 w-full rounded-lg border border-slate-200 px-3 text-sm font-normal outline-none focus:border-[#23c6c8]"
                                                />
                                            </label>
                                            <InputError
                                                class="mt-1"
                                                :message="form.errors.hire_date"
                                            />
                                        </div>

                                        <div>
                                            <label
                                                class="block text-xs font-semibold text-slate-700"
                                                >Salario diario (MXN)
                                                <span class="text-red-600"
                                                    >*</span
                                                >
                                                <input
                                                    v-model="form.daily_salary"
                                                    type="number"
                                                    required
                                                    min="1"
                                                    max="999999.99"
                                                    step="0.01"
                                                    placeholder="Ej. 650.00"
                                                    class="mt-1.5 block h-10 w-full rounded-lg border border-slate-200 px-3 font-mono text-sm font-normal outline-none focus:border-[#23c6c8]"
                                                />
                                            </label>
                                            <p
                                                class="mt-1 text-[11px] text-slate-500"
                                            >
                                                Mensual estimado (30 días):
                                                <strong
                                                    class="font-semibold text-slate-700"
                                                    >${{
                                                        estimatedMonthlySalary
                                                    }}
                                                    MXN</strong
                                                >
                                            </p>
                                            <InputError
                                                class="mt-1"
                                                :message="
                                                    form.errors.daily_salary
                                                "
                                            />
                                        </div>

                                        <div>
                                            <label
                                                class="block text-xs font-semibold text-slate-700"
                                                >Tarifa hora extra (MXN/h)
                                                <input
                                                    v-model="form.overtime_rate"
                                                    type="number"
                                                    min="0"
                                                    max="999999.99"
                                                    step="0.01"
                                                    :placeholder="`Auto ($${suggestedOvertimeRate}/h)`"
                                                    class="mt-1.5 block h-10 w-full rounded-lg border border-slate-200 px-3 font-mono text-sm font-normal outline-none focus:border-[#23c6c8]"
                                                />
                                            </label>
                                            <p
                                                class="mt-1 text-[11px] text-slate-500"
                                            >
                                                Opcional. Vacío calcula hora
                                                doble automática.
                                            </p>
                                            <InputError
                                                class="mt-1"
                                                :message="
                                                    form.errors.overtime_rate
                                                "
                                            />
                                        </div>

                                        <div>
                                            <label
                                                class="block text-xs font-semibold text-slate-700"
                                                >Área
                                                <span class="text-red-600"
                                                    >*</span
                                                >
                                                <select
                                                    v-model="form.area_id"
                                                    required
                                                    class="mt-1.5 block h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm font-normal outline-none focus:border-[#23c6c8]"
                                                    @change="handleAreaChange"
                                                >
                                                    <option
                                                        v-for="area in catalogs.areas"
                                                        :key="area.id"
                                                        :value="area.id"
                                                    >
                                                        {{ area.code }} —
                                                        {{ area.name }}
                                                    </option>
                                                </select>
                                            </label>
                                            <InputError
                                                class="mt-1"
                                                :message="form.errors.area_id"
                                            />
                                        </div>

                                        <div>
                                            <label
                                                class="block text-xs font-semibold text-slate-700"
                                                >Puesto
                                                <span class="text-red-600"
                                                    >*</span
                                                >
                                                <select
                                                    v-model="form.position_id"
                                                    required
                                                    class="mt-1.5 block h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm font-normal outline-none focus:border-[#23c6c8]"
                                                >
                                                    <option
                                                        v-for="pos in availablePositions"
                                                        :key="pos.id"
                                                        :value="pos.id"
                                                    >
                                                        {{ pos.code }} —
                                                        {{ pos.name }}
                                                    </option>
                                                </select>
                                            </label>
                                            <InputError
                                                class="mt-1"
                                                :message="
                                                    form.errors.position_id
                                                "
                                            />
                                        </div>

                                        <div>
                                            <label
                                                class="block text-xs font-semibold text-slate-700"
                                                >Frecuencia de nómina
                                                <span class="text-red-600"
                                                    >*</span
                                                >
                                                <select
                                                    v-model="
                                                        form.payroll_frequency_id
                                                    "
                                                    required
                                                    class="mt-1.5 block h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm font-normal outline-none focus:border-[#23c6c8]"
                                                >
                                                    <option
                                                        v-for="freq in catalogs.frequencies"
                                                        :key="freq.id"
                                                        :value="freq.id"
                                                    >
                                                        {{ freq.name }} ({{
                                                            freq.days
                                                        }}
                                                        días)
                                                    </option>
                                                </select>
                                            </label>
                                            <InputError
                                                class="mt-1"
                                                :message="
                                                    form.errors
                                                        .payroll_frequency_id
                                                "
                                            />
                                        </div>

                                        <div>
                                            <label
                                                class="block text-xs font-semibold text-slate-700"
                                                >Rol en el sistema
                                                <span class="text-red-600"
                                                    >*</span
                                                >
                                                <select
                                                    v-model="form.role_id"
                                                    required
                                                    class="mt-1.5 block h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm font-normal outline-none focus:border-[#23c6c8]"
                                                >
                                                    <option
                                                        v-for="role in catalogs.roles"
                                                        :key="role.id"
                                                        :value="role.id"
                                                    >
                                                        {{ role.name }}
                                                    </option>
                                                </select>
                                            </label>
                                            <p
                                                class="mt-1 text-[11px] text-slate-500"
                                            >
                                                Define permisos (ej.
                                                Administrador / RH acceden a
                                                Pre-nómina; General solo
                                                Dashboard y Checador).
                                            </p>
                                            <InputError
                                                class="mt-1"
                                                :message="form.errors.role_id"
                                            />
                                        </div>

                                        <div>
                                            <label
                                                class="block text-xs font-semibold text-slate-700"
                                                >Estado
                                                <select
                                                    v-model="form.status"
                                                    class="mt-1.5 block h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm font-normal outline-none focus:border-[#23c6c8]"
                                                >
                                                    <option value="activo">
                                                        Activo
                                                    </option>
                                                    <option value="inactivo">
                                                        Inactivo
                                                    </option>
                                                </select>
                                            </label>
                                            <InputError
                                                class="mt-1"
                                                :message="form.errors.status"
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div
                                    class="space-y-3 border-t border-slate-100 pt-5"
                                >
                                    <p
                                        class="flex items-center gap-1.5 text-[11px] font-semibold tracking-wider text-slate-500 uppercase"
                                    >
                                        <KeyRound
                                            class="size-3.5 text-[#139b9e]"
                                        />
                                        Cuenta de acceso al sistema y checador
                                    </p>

                                    <div
                                        v-if="employee?.linked_account_email"
                                        class="rounded-lg border border-emerald-200 bg-emerald-50/70 px-3.5 py-2.5 text-xs text-emerald-800"
                                    >
                                        Este empleado ya cuenta con acceso
                                        vinculado:
                                        <strong class="font-mono">{{
                                            employee.linked_account_email
                                        }}</strong>
                                    </div>

                                    <template v-else-if="canCreateAccount">
                                        <label
                                            class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-cyan-200 bg-cyan-50/50 p-3 text-xs text-slate-700"
                                        >
                                            <input
                                                v-model="form.create_account"
                                                type="checkbox"
                                                class="mt-0.5 rounded border-slate-300 text-[#139b9e]"
                                            />
                                            <span>
                                                <strong
                                                    class="font-semibold text-slate-900"
                                                >
                                                    Crear usuario vinculado y
                                                    descargar credenciales (.txt)
                                                </strong>
                                                <br />
                                                Genera correo
                                                <code>primernombre.puesto@empresa.com</code>,
                                                contraseña segura e incluye el
                                                RFC de la empresa para iniciar
                                                sesión y checar de inmediato.
                                            </span>
                                        </label>
                                        <InputError
                                            :message="
                                                form.errors.create_account
                                            "
                                        />

                                        <div
                                            v-if="form.create_account"
                                            class="grid gap-3 rounded-lg border border-slate-200 bg-slate-50/70 p-3.5 sm:grid-cols-2"
                                        >
                                            <div>
                                                <label
                                                    class="block text-xs font-semibold text-slate-700"
                                                    >Nombre de empresa (@correo)
                                                    <input
                                                        v-model="
                                                            form.email_company_name
                                                        "
                                                        type="text"
                                                        maxlength="120"
                                                        placeholder="Ej. Mi Empresa"
                                                        class="mt-1.5 block h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs font-normal outline-none focus:border-[#23c6c8]"
                                                    />
                                                </label>
                                                <p
                                                    v-if="company?.rfc"
                                                    class="mt-1 text-[11px] text-slate-500"
                                                >
                                                    RFC incluido en .txt:
                                                    <strong
                                                        class="font-mono text-slate-700"
                                                        >{{
                                                            company.rfc
                                                        }}</strong
                                                    >
                                                </p>
                                            </div>

                                            <div>
                                                <label
                                                    class="block text-xs font-semibold text-slate-700"
                                                    >Rol de acceso
                                                    <select
                                                        v-model="
                                                            form.account_role_id
                                                        "
                                                        class="mt-1.5 block h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs font-normal outline-none focus:border-[#23c6c8]"
                                                    >
                                                        <option
                                                            v-for="role in catalogs.roles"
                                                            :key="role.id"
                                                            :value="role.id"
                                                        >
                                                            {{ role.name }}
                                                        </option>
                                                    </select>
                                                </label>
                                            </div>

                                            <div class="sm:col-span-2">
                                                <div
                                                    class="mb-1 flex items-center justify-between gap-2"
                                                >
                                                    <span
                                                        class="text-xs font-semibold text-slate-700"
                                                    >
                                                        Correo generado
                                                    </span>
                                                    <label
                                                        class="inline-flex cursor-pointer items-center gap-1.5 text-[11px] text-[#139b9e]"
                                                    >
                                                        <input
                                                            v-model="
                                                                form.account_auto_email
                                                            "
                                                            type="checkbox"
                                                            class="rounded border-slate-300"
                                                        />
                                                        Automático
                                                    </label>
                                                </div>
                                                <input
                                                    v-model="form.account_email"
                                                    type="email"
                                                    :readonly="
                                                        form.account_auto_email
                                                    "
                                                    placeholder="primernombre.puesto@empresa.com"
                                                    class="block h-9 w-full rounded-lg border border-slate-200 bg-white px-3 font-mono text-xs outline-none read-only:bg-slate-100 read-only:text-slate-700 focus:border-[#23c6c8]"
                                                />
                                                <InputError
                                                    class="mt-1"
                                                    :message="
                                                        form.errors
                                                            .account_email
                                                    "
                                                />
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <div
                                class="flex items-center justify-between gap-2 border-t border-slate-100 px-6 py-4"
                            >
                                <button
                                    v-if="!employee"
                                    type="button"
                                    class="inline-flex h-10 items-center gap-1.5 rounded-lg px-4 text-xs font-semibold text-[#139b9e] hover:bg-cyan-50"
                                    @click="fillDummyData"
                                >
                                    <Sparkles class="size-3.5" />
                                    Datos de prueba
                                </button>
                                <span v-else />
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        class="h-10 rounded-lg px-4 text-xs font-semibold text-slate-600 hover:bg-slate-100"
                                        @click="emit('close')"
                                    >
                                        Cancelar
                                    </button>
                                    <button
                                        type="submit"
                                        :disabled="form.processing"
                                        class="h-10 rounded-lg bg-[#23c6c8] px-4 text-xs font-semibold text-white transition hover:bg-[#1bb2b4] disabled:opacity-50"
                                    >
                                        {{
                                            form.processing
                                                ? 'Guardando...'
                                                : employee
                                                  ? 'Guardar cambios'
                                                  : form.create_account
                                                    ? 'Registrar y generar .txt'
                                                    : 'Registrar empleado'
                                        }}
                                    </button>
                                </div>
                            </div>
                        </form>
                    </aside>
                </NexusViewTransition>
            </div>
        </Transition>
    </Teleport>
</template>
