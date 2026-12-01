<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import NexusCredentialsModal from '@/components/nexus/NexusCredentialsModal.vue';
import {
    buildAutoCompanyEmail,
    downloadCredentialsTxt,
    type GeneratedCredentials,
} from '@/lib/credentialsExport';

type Company = {
    id: number;
    name: string;
    rfc: string | null;
    is_active: boolean;
};
type Role = { id: number; name: string };
type AdminEmployee = {
    id: number;
    company_id: number;
    code: string;
    first_name: string;
    last_name: string;
    name: string;
    position_name: string;
    daily_salary: number;
    linked_user_id: number | null;
};
type CompanyUser = {
    id: number;
    name: string;
    email: string;
    company_id: number;
    role_id: number;
    employee_id: number | null;
    employee_label: string | null;
    company_name: string;
    role_name: string;
    password_set_at: string | null;
};

const props = withDefaults(
    defineProps<{
        companies: Company[];
        roles: Role[];
        users: CompanyUser[];
        employees?: AdminEmployee[];
    }>(),
    {
        employees: () => [],
    },
);

const message = ref('');
const error = ref('');
const credentialsModal = ref<GeneratedCredentials | null>(null);
const companyForm = useForm({ name: '', rfc: '' });
const rfcs = reactive<Record<number, string>>(
    Object.fromEntries(
        props.companies.map((company) => [company.id, company.rfc ?? '']),
    ),
);

const userForm = useForm({
    name: '',
    email: '',
    company_id: '' as number | '',
    role_id: '' as number | '',
    employee_id: '' as number | '',
    position_name: '',
    company_domain_name: '',
    auto_email: true,
    generate_password: true,
});

const assignments = reactive<
    Record<
        number,
        { company_id: number; role_id: number; employee_id: number | '' }
    >
>({});

const syncAssignments = (users: CompanyUser[]): void => {
    users.forEach((user) => {
        assignments[user.id] = {
            company_id: user.company_id,
            role_id: user.role_id,
            employee_id: user.employee_id ?? '',
        };
    });
};

syncAssignments(props.users);

watch(
    () => props.users,
    (nextUsers) => syncAssignments(nextUsers),
    { deep: true },
);

watch(
    () => props.companies,
    (nextCompanies) => {
        nextCompanies.forEach((company) => {
            if (!(company.id in rfcs)) {
                rfcs[company.id] = company.rfc ?? '';
            }
        });
    },
    { deep: true },
);

const selectedCompany = computed(() =>
    props.companies.find((c) => c.id === Number(userForm.company_id)) ?? null,
);

const availableCompanyEmployees = computed(() => {
    if (!userForm.company_id) {
        return [];
    }
    const companyId = Number(userForm.company_id);

    return props.employees.filter(
        (emp) => emp.company_id === companyId && emp.linked_user_id === null,
    );
});

const employeesForUserRow = (user: CompanyUser): AdminEmployee[] => {
    const companyId = assignments[user.id]?.company_id ?? user.company_id;

    return props.employees.filter(
        (emp) =>
            emp.company_id === companyId &&
            (emp.linked_user_id === null || emp.linked_user_id === user.id),
    );
};

const previewEmail = computed(() => {
    const companyName =
        userForm.company_domain_name.trim() ||
        selectedCompany.value?.name ||
        '';
    if (!companyName && !userForm.name.trim()) {
        return '';
    }

    return buildAutoCompanyEmail(
        userForm.name,
        userForm.position_name,
        companyName,
    );
});

watch(
    () => userForm.company_id,
    (nextCompanyId) => {
        const company = props.companies.find(
            (c) => c.id === Number(nextCompanyId),
        );
        userForm.company_domain_name = company?.name ?? '';
        userForm.employee_id = '';
    },
);

watch(
    () => userForm.employee_id,
    (nextEmpId) => {
        if (!nextEmpId) {
            return;
        }
        const emp = props.employees.find((e) => e.id === Number(nextEmpId));
        if (emp) {
            userForm.name = emp.name;
            userForm.position_name = emp.position_name;
        }
    },
);

watch(
    [
        () => userForm.auto_email,
        () => userForm.name,
        () => userForm.position_name,
        () => userForm.company_domain_name,
        () => selectedCompany.value?.name,
    ],
    () => {
        if (userForm.auto_email) {
            userForm.email = previewEmail.value;
        }
    },
);

let stopFlashListener: (() => void) | null = null;

onMounted(() => {
    stopFlashListener = router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const creds = flash?.generatedCredentials as
            | GeneratedCredentials
            | undefined;
        if (!creds) {
            return;
        }
        credentialsModal.value = creds;
        downloadCredentialsTxt(creds);
    });
});

onBeforeUnmount(() => {
    stopFlashListener?.();
});

function regenerateEmail() {
    userForm.auto_email = true;
    userForm.email = previewEmail.value;
}

function createCompany() {
    companyForm.post('/admin/companies', {
        onSuccess: () => {
            props.companies.forEach((company) => {
                rfcs[company.id] = company.rfc ?? '';
            });
            companyForm.reset();
            message.value = 'Empresa creada.';
        },
    });
}

function updateRfc(company: Company) {
    message.value = '';
    error.value = '';
    router.patch(
        `/admin/companies/${company.id}`,
        { rfc: rfcs[company.id] ?? '' },
        {
            preserveScroll: true,
            onSuccess: () => (message.value = 'RFC actualizado.'),
            onError: (errors) => {
                error.value = errors.rfc || 'No se pudo actualizar el RFC.';
            },
        },
    );
}

function createUser() {
    message.value = '';
    error.value = '';
    const generatePwd = userForm.generate_password;

    userForm
        .transform((data) => ({
            ...data,
            email: data.auto_email ? '' : data.email,
            employee_id: data.employee_id === '' ? null : Number(data.employee_id),
        }))
        .post('/admin/users', {
            preserveScroll: true,
            onSuccess: () => {
                userForm.reset();
                userForm.auto_email = true;
                userForm.generate_password = true;
                message.value = generatePwd
                    ? 'Usuario creado con contraseña segura. Se descargó el archivo .txt con RFC y credenciales.'
                    : 'Usuario creado. Se procesó su invitación por correo.';
            },
        });
}

function updateUser(user: CompanyUser) {
    message.value = '';
    error.value = '';
    const assignment = assignments[user.id];
    if (!assignment) return;

    router.patch(
        `/admin/users/${user.id}`,
        {
            company_id: assignment.company_id,
            role_id: assignment.role_id,
            employee_id:
                assignment.employee_id === ''
                    ? null
                    : Number(assignment.employee_id),
        },
        {
            preserveScroll: true,
            onSuccess: () => (message.value = 'Asignación actualizada.'),
            onError: (errors) => {
                error.value =
                    errors.employee_id ||
                    errors.company_id ||
                    errors.role_id ||
                    'No se pudo actualizar el usuario.';
            },
        },
    );
}

function resend(user: CompanyUser) {
    router.post(
        `/admin/users/${user.id}/resend-invitation`,
        {},
        {
            onSuccess: () =>
                (message.value = 'Invitación procesada nuevamente.'),
            onError: () => {
                error.value = 'No se pudo reenviar la invitación.';
            },
        },
    );
}
</script>

<template>
    <Head title="Administración de la plataforma" />
    <div class="mb-8">
        <p class="text-sm font-medium text-cyan-700">
            NexusERP / Administración
        </p>
        <h1 class="mt-1 text-3xl font-semibold tracking-tight">
            Empresas y accesos
        </h1>
        <p class="mt-2 text-sm text-slate-600">
            Crea empresas, genera usuarios vinculados a empleados con correo
            automático (<code>primernombre.puesto@empresa.com</code>), RFC y
            contraseña segura descargable en <code>.txt</code>.
        </p>
    </div>

    <p
        v-if="message"
        role="status"
        class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800"
    >
        {{ message }}
    </p>
    <p
        v-if="error"
        role="alert"
        class="mb-5 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700"
    >
        {{ error }}
    </p>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded-xl border border-slate-200 bg-white p-6">
            <h2 class="text-lg font-semibold">Nueva empresa</h2>
            <form
                class="mt-5 flex flex-wrap gap-3"
                @submit.prevent="createCompany"
            >
                <div class="min-w-0 flex-1">
                    <label
                        for="company-name"
                        class="mb-1 block text-sm font-medium"
                        >Nombre</label
                    >
                    <input
                        id="company-name"
                        v-model="companyForm.name"
                        required
                        maxlength="255"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p
                        v-if="companyForm.errors.name"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ companyForm.errors.name }}
                    </p>
                </div>
                <div class="w-44">
                    <label
                        for="company-rfc"
                        class="mb-1 block text-sm font-medium"
                        >RFC</label
                    >
                    <input
                        id="company-rfc"
                        v-model="companyForm.rfc"
                        required
                        maxlength="15"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm uppercase"
                    />
                    <p
                        v-if="companyForm.errors.rfc"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ companyForm.errors.rfc }}
                    </p>
                </div>
                <button
                    type="submit"
                    :disabled="companyForm.processing"
                    class="self-end rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    Crear
                </button>
            </form>
            <ul class="mt-6 divide-y divide-slate-100">
                <li
                    v-for="company in companies"
                    :key="company.id"
                    class="flex items-center justify-between gap-3 py-2 text-sm"
                >
                    <span class="min-w-0 truncate"
                        >{{ company.name }}
                        <span class="text-slate-500"
                            >#{{ company.id }}</span
                        ></span
                    >
                    <form
                        class="flex shrink-0 items-center gap-2"
                        @submit.prevent="updateRfc(company)"
                    >
                        <input
                            v-model="rfcs[company.id]"
                            :aria-label="`RFC de ${company.name}`"
                            placeholder="Sin RFC"
                            required
                            maxlength="15"
                            class="w-36 rounded border border-slate-300 px-2 py-1 text-sm uppercase placeholder:normal-case"
                        />
                        <button type="submit" class="font-medium text-cyan-700">
                            Guardar
                        </button>
                    </form>
                </li>
            </ul>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-6">
            <h2 class="text-lg font-semibold">
                Crear usuario y vincular empleado
            </h2>
            <p class="mt-1 text-sm text-slate-500">
                Genera automáticamente su correo
                <code>primernombre.puesto@empresa.com</code>, vincula su
                empleado para el checador y descarga un <code>.txt</code> con
                RFC y contraseña segura.
            </p>
            <form class="mt-5 grid gap-3.5" @submit.prevent="createUser">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label
                            for="user-company"
                            class="mb-1 block text-sm font-medium"
                            >Empresa</label
                        >
                        <select
                            id="user-company"
                            v-model="userForm.company_id"
                            required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="" disabled>Selecciona una</option>
                            <option
                                v-for="company in companies.filter(
                                    (item) => item.is_active,
                                )"
                                :key="company.id"
                                :value="company.id"
                            >
                                {{ company.name }}
                            </option>
                        </select>
                        <p
                            v-if="selectedCompany"
                            class="mt-1 text-xs text-slate-500"
                        >
                            RFC:
                            <span
                                class="font-mono font-semibold text-slate-800"
                            >
                                {{ selectedCompany.rfc || 'Sin RFC registrado' }}
                            </span>
                        </p>
                        <p
                            v-if="userForm.errors.company_id"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ userForm.errors.company_id }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="user-role"
                            class="mb-1 block text-sm font-medium"
                            >Rol</label
                        >
                        <select
                            id="user-role"
                            v-model="userForm.role_id"
                            required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="" disabled>Selecciona uno</option>
                            <option
                                v-for="role in roles"
                                :key="role.id"
                                :value="role.id"
                            >
                                {{ role.name }}
                            </option>
                        </select>
                        <p
                            v-if="userForm.errors.role_id"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ userForm.errors.role_id }}
                        </p>
                    </div>
                </div>

                <div>
                    <label
                        for="user-company-domain"
                        class="mb-1 block text-sm font-medium"
                        >Nombre de empresa para el correo (@empresa.com)</label
                    >
                    <input
                        id="user-company-domain"
                        v-model="userForm.company_domain_name"
                        type="text"
                        maxlength="120"
                        placeholder="Ej. Mi Empresa (generará @miempresa.com)"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>

                <div>
                    <label
                        for="user-employee"
                        class="mb-1 block text-sm font-medium"
                        >Vincular con empleado (opcional)</label
                    >
                    <select
                        id="user-employee"
                        v-model="userForm.employee_id"
                        :disabled="!userForm.company_id"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:bg-slate-100"
                    >
                        <option value="">
                            {{
                                !userForm.company_id
                                    ? 'Primero selecciona una empresa'
                                    : availableCompanyEmployees.length === 0
                                      ? 'Sin empleados disponibles por vincular'
                                      : 'Sin vincular por ahora'
                            }}
                        </option>
                        <option
                            v-for="emp in availableCompanyEmployees"
                            :key="emp.id"
                            :value="emp.id"
                        >
                            {{ emp.code ? `${emp.code} — ` : ''
                            }}{{ emp.name
                            }}{{
                                emp.position_name
                                    ? ` (${emp.position_name})`
                                    : ''
                            }}
                            · ${{ emp.daily_salary.toFixed(2) }}/día
                        </option>
                    </select>
                    <p
                        v-if="userForm.errors.employee_id"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ userForm.errors.employee_id }}
                    </p>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label
                            for="user-name"
                            class="mb-1 block text-sm font-medium"
                            >Nombre</label
                        >
                        <input
                            id="user-name"
                            v-model="userForm.name"
                            required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p
                            v-if="userForm.errors.name"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ userForm.errors.name }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="user-position"
                            class="mb-1 block text-sm font-medium"
                            >Puesto (para el correo)</label
                        >
                        <input
                            id="user-position"
                            v-model="userForm.position_name"
                            type="text"
                            maxlength="120"
                            placeholder="Ej. Gerente, Ventas, RH"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>

                <div>
                    <div class="mb-1 flex items-center justify-between gap-2">
                        <label for="user-email" class="block text-sm font-medium"
                            >Correo electrónico</label
                        >
                        <label
                            class="inline-flex cursor-pointer items-center gap-1.5 text-xs text-cyan-800"
                        >
                            <input
                                v-model="userForm.auto_email"
                                type="checkbox"
                                class="rounded border-slate-300 text-cyan-700"
                            />
                            Automático (primernombre.puesto@empresa.com)
                        </label>
                    </div>
                    <div class="flex gap-2">
                        <input
                            id="user-email"
                            v-model="userForm.email"
                            type="email"
                            :required="!userForm.auto_email"
                            :readonly="userForm.auto_email"
                            placeholder="nombre.puesto@empresa.com"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm read-only:bg-slate-50 read-only:text-slate-700"
                        />
                        <button
                            v-if="!userForm.auto_email"
                            type="button"
                            class="shrink-0 rounded-lg border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                            @click="regenerateEmail"
                        >
                            Auto
                        </button>
                    </div>
                    <p
                        v-if="userForm.errors.email"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ userForm.errors.email }}
                    </p>
                </div>

                <label
                    class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-cyan-200 bg-cyan-50/50 p-3 text-xs text-slate-700"
                >
                    <input
                        v-model="userForm.generate_password"
                        type="checkbox"
                        class="mt-0.5 rounded border-slate-300 text-cyan-700"
                    />
                    <span>
                        <strong class="font-semibold text-slate-900">
                            Generar contraseña segura y descargar archivo .txt
                        </strong>
                        <br />
                        Activa la cuenta de inmediato, envía el RFC de la
                        empresa y guarda las credenciales en un
                        <code>.txt</code>. Si desmarcas esta opción, se enviará
                        invitación por correo.
                    </span>
                </label>

                <button
                    type="submit"
                    :disabled="userForm.processing"
                    class="mt-1 rounded-lg bg-cyan-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-cyan-800 disabled:opacity-50"
                >
                    {{
                        userForm.processing
                            ? 'Creando...'
                            : userForm.generate_password
                              ? 'Crear usuario y generar .txt'
                              : 'Crear y enviar invitación'
                    }}
                </button>
            </form>
        </section>
    </div>

    <section class="mt-6 rounded-xl border border-slate-200 bg-white p-6">
        <h2 class="text-lg font-semibold">Usuarios de empresas</h2>
        <p v-if="users.length === 0" class="mt-4 text-sm text-slate-500">
            Aún no hay usuarios invitados.
        </p>
        <div v-else class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[920px] text-left text-sm">
                <thead class="border-b border-slate-200 text-slate-500">
                    <tr>
                        <th class="py-2">Usuario</th>
                        <th>Empresa</th>
                        <th>Rol</th>
                        <th>Empleado vinculado</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="user in users"
                        :key="user.id"
                        class="border-b border-slate-100"
                    >
                        <td class="py-3 pr-3">
                            <span class="font-medium">{{ user.name }}</span
                            ><br /><span class="font-mono text-xs text-slate-500">{{
                                user.email
                            }}</span>
                        </td>
                        <td class="pr-2">
                            <select
                                v-if="assignments[user.id]"
                                v-model.number="
                                    assignments[user.id]!.company_id
                                "
                                :disabled="!!user.password_set_at"
                                class="rounded border border-slate-300 p-2 disabled:bg-slate-100"
                            >
                                <option
                                    v-for="company in companies.filter(
                                        (item) => item.is_active,
                                    )"
                                    :key="company.id"
                                    :value="company.id"
                                >
                                    {{ company.name }}
                                </option>
                            </select>
                        </td>
                        <td class="pr-2">
                            <select
                                v-if="assignments[user.id]"
                                v-model.number="assignments[user.id]!.role_id"
                                class="rounded border border-slate-300 p-2"
                            >
                                <option
                                    v-for="role in roles"
                                    :key="role.id"
                                    :value="role.id"
                                >
                                    {{ role.name }}
                                </option>
                            </select>
                        </td>
                        <td class="pr-2">
                            <select
                                v-if="assignments[user.id]"
                                v-model="assignments[user.id]!.employee_id"
                                class="max-w-[240px] rounded border border-slate-300 p-2 text-xs"
                            >
                                <option value="">Sin vincular</option>
                                <option
                                    v-for="emp in employeesForUserRow(user)"
                                    :key="emp.id"
                                    :value="emp.id"
                                >
                                    {{ emp.code ? `${emp.code} — ` : ''
                                    }}{{ emp.name }}
                                </option>
                            </select>
                        </td>
                        <td class="pr-2">
                            {{ user.password_set_at ? 'Activo' : 'Pendiente' }}
                        </td>
                        <td class="space-x-3 whitespace-nowrap">
                            <button
                                type="button"
                                class="font-medium text-cyan-700"
                                @click="updateUser(user)"
                            >
                                Guardar</button
                            ><button
                                v-if="!user.password_set_at"
                                type="button"
                                class="font-medium text-slate-600"
                                @click="resend(user)"
                            >
                                Reenviar
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <NexusCredentialsModal
        :credentials="credentialsModal"
        @close="credentialsModal = null"
    />
</template>
