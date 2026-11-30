<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Bot,
    Check,
    ChevronDown,
    CircleCheck,
    FileText,
    Mail,
    Megaphone,
    Menu,
    Minus,
    ShieldCheck,
    Smartphone,
    Upload,
    Users,
    WalletCards,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { login } from '@/routes';
import { home as appHome } from '@/routes/app';

const page = usePage();
const isLoggedIn = computed(() => Boolean(page.props.auth?.user));

const root = ref<HTMLElement | null>(null);
const revealReady = ref(false);
const menuOpen = ref(false);
let observer: IntersectionObserver | null = null;

const navLinks = [
    { id: 'modulos', label: 'Módulos' },
    { id: 'nomina', label: 'Pre-nómina' },
    { id: 'accesos', label: 'Accesos' },
    { id: 'preguntas', label: 'Preguntas' },
];

function goTo(id: string): void {
    menuOpen.value = false;
    const reduce = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;
    document
        .getElementById(id)
        ?.scrollIntoView({
            behavior: reduce ? 'auto' : 'smooth',
            block: 'start',
        });
}

onMounted(() => {
    revealReady.value = true;

    if (!('IntersectionObserver' in window) || !root.value) {
        root.value
            ?.querySelectorAll('[data-reveal]')
            .forEach((el) => el.classList.add('is-visible'));
        return;
    }

    observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer?.unobserve(entry.target);
                }
            });
        },
        { threshold: 0.12, rootMargin: '0px 0px -40px 0px' },
    );

    root.value
        .querySelectorAll('[data-reveal]')
        .forEach((el) => observer?.observe(el));
});

onBeforeUnmount(() => observer?.disconnect());

/* ---------- Garantías ---------- */
const guarantees = [
    {
        icon: ShieldCheck,
        title: 'Datos aislados por empresa',
        text: 'Cada usuario ve solo la información de su propia empresa.',
    },
    {
        icon: Users,
        title: 'Acceso por rol',
        text: 'Marketing, Recursos Humanos y Administración ven lo suyo.',
    },
    {
        icon: CircleCheck,
        title: 'Confirmación antes de actuar',
        text: 'Las acciones que cambian datos piden tu confirmación.',
    },
    {
        icon: Mail,
        title: 'Alta por invitación',
        text: 'Tu administrador crea la cuenta y te envía la invitación.',
    },
];

/* ---------- Módulos (tabs) ---------- */
type ModuleId = 'crm' | 'payroll' | 'ia';

const modules: {
    id: ModuleId;
    tab: string;
    icon: typeof Megaphone;
    eyebrow: string;
    title: string;
    text: string;
    points: string[];
}[] = [
    {
        id: 'crm',
        tab: 'CRM y campañas',
        icon: Megaphone,
        eyebrow: 'CRM y campañas',
        title: 'Cada lead de Meta llega a tu CRM, no a una hoja suelta.',
        text: 'Conecta tu Business Manager, vincula las cuentas publicitarias y páginas, e importa los leads de tus formularios. Después das seguimiento a cada cliente y consultas cómo rinde cada campaña.',
        points: [
            'Conexión con Meta desde Configuración, con OAuth',
            'Campañas por cuenta publicitaria y rango de fechas',
            'Importación de leads de formularios de Meta',
            'Ficha de cliente con sus datos de contacto y origen',
        ],
    },
    {
        id: 'payroll',
        tab: 'Pre-nómina',
        icon: WalletCards,
        eyebrow: 'Pre-nómina',
        title: 'Asistencias y nómina cuadradas antes de aprobar.',
        text: 'Registra empleados, horarios y asistencias. Cada periodo avanza por estados explícitos, con recálculo y ajustes manuales antes de la aprobación de Recursos Humanos.',
        points: [
            'Alta de empleados y carga masiva por CSV con vista previa',
            'Horarios por empleado y detalle de cada asistencia',
            'Ajustes por concepto y recálculo del periodo',
            'Catálogos de áreas, puestos, frecuencias y conceptos',
        ],
    },
    {
        id: 'ia',
        tab: 'Nexus IA',
        icon: Bot,
        eyebrow: 'Nexus IA',
        title: 'Un asistente que solo responde con los datos de tu empresa.',
        text: 'Pregunta en lenguaje natural. Nexus consulta tus datos, genera reportes en PDF con gráficas y, cuando una acción modifica información, te la presenta para que la confirmes antes de ejecutarla.',
        points: [
            'Consultas sobre leads, clientes y nómina',
            'Reportes en PDF con gráficas',
            'Acciones que requieren tu confirmación',
            'Vinculación con WhatsApp para consultar desde el celular',
        ],
    },
];

const activeTab = ref<ModuleId>('crm');
const activeModule = computed(
    () => modules.find((m) => m.id === activeTab.value) ?? modules[0],
);

function onTabKeydown(event: KeyboardEvent, index: number): void {
    const last = modules.length - 1;
    let next = index;
    if (event.key === 'ArrowRight') next = index === last ? 0 : index + 1;
    else if (event.key === 'ArrowLeft') next = index === 0 ? last : index - 1;
    else if (event.key === 'Home') next = 0;
    else if (event.key === 'End') next = last;
    else return;

    event.preventDefault();
    activeTab.value = modules[next].id;
    document.getElementById(`tab-${modules[next].id}`)?.focus();
}

/* ---------- Datos ilustrativos ---------- */
const leadBars = [14, 22, 18, 30, 26, 38, 34];
const maxBar = Math.max(...leadBars);

const sampleLeads = [
    {
        name: 'Mariana Torres',
        campaign: 'Mantenimiento industrial',
        when: 'Hace 12 min',
    },
    {
        name: 'Jorge Salinas',
        campaign: 'Cotización de servicios',
        when: 'Hace 1 h',
    },
    {
        name: 'Carolina Vega',
        campaign: 'Mantenimiento industrial',
        when: 'Hace 3 h',
    },
];

const periodStates = ['Borrador', 'En Revisión', 'Aprobado RH', 'Cerrado'];

const sampleRows = [
    { name: 'Ana Ríos', area: 'Operaciones', status: 'Correcto' },
    { name: 'Luis Montes', area: 'Almacén', status: 'Revisar' },
    { name: 'Paola Duarte', area: 'Ventas', status: 'Correcto' },
    { name: 'Iván Cortés', area: 'Operaciones', status: 'Correcto' },
];

/* ---------- Flujo de pre-nómina ---------- */
const payrollFlow = [
    {
        step: '01',
        state: 'Borrador',
        title: 'Abres el periodo',
        text: 'Defines frecuencia y fechas, y registras las asistencias de cada empleado contra su horario.',
    },
    {
        step: '02',
        state: 'En Revisión',
        title: 'Recalculas y ajustas',
        text: 'Corriges conceptos por persona y recalculas el periodo hasta que cuadre.',
    },
    {
        step: '03',
        state: 'Aprobado RH',
        title: 'Recursos Humanos aprueba',
        text: 'Con los registros revisados, RH da su visto bueno al periodo.',
    },
    {
        step: '04',
        state: 'Cerrado',
        title: 'Cierras y exportas',
        text: 'El periodo se cierra y puedes exportar la pre-nómina.',
    },
];

/* ---------- Accesos ---------- */
const accessColumns = [
    'CRM y campañas',
    'Configuración de Meta',
    'Pre-nómina',
    'Nexus IA',
];

const accessRows: { role: string; hint: string; access: boolean[] }[] = [
    {
        role: 'Administrador',
        hint: 'Gestiona la empresa',
        access: [true, true, true, true],
    },
    {
        role: 'Marketing',
        hint: 'Leads, clientes y campañas',
        access: [true, false, false, true],
    },
    {
        role: 'Recursos Humanos',
        hint: 'Empleados, asistencias y periodos',
        access: [false, false, true, true],
    },
    {
        role: 'General',
        hint: 'Consulta general',
        access: [false, false, false, true],
    },
];

/* ---------- Preguntas ---------- */
const faqs = [
    {
        q: '¿Cómo obtengo acceso a NexusERP?',
        a: 'Por invitación. El administrador de tu empresa te da de alta con tu correo y tu rol; recibes un enlace para establecer tu contraseña y después entras desde la página de acceso.',
    },
    {
        q: '¿Qué datos puede consultar Nexus, el asistente?',
        a: 'Solo los de la empresa del usuario que pregunta. Si no hay información suficiente, Nexus lo dice en lugar de responder de memoria.',
    },
    {
        q: '¿Nexus puede modificar información por su cuenta?',
        a: 'No sin tu aprobación. Cuando una acción cambia datos, Nexus te la presenta y solo se ejecuta si la confirmas.',
    },
    {
        q: '¿Cómo cargo a mis empleados?',
        a: 'Puedes darlos de alta uno por uno o subir un archivo CSV. Antes de confirmar la carga ves una vista previa para detectar errores.',
    },
    {
        q: '¿Quién conecta la cuenta de Meta?',
        a: 'El administrador de la empresa, desde Configuración del CRM. Marketing trabaja después con las cuentas y páginas que se vincularon.',
    },
];
</script>

<template>
    <Head title="NexusERP · CRM, pre-nómina y asistente de IA">
        <meta
            name="description"
            content="NexusERP reúne tus leads de Meta, tus clientes, la pre-nómina y a Nexus, un asistente de IA que responde con los datos de tu empresa."
        />
        <meta
            property="og:title"
            content="NexusERP · CRM, pre-nómina y asistente de IA"
        />
        <meta
            property="og:description"
            content="Leads de Meta, asistencias y nómina en un mismo lugar, con acceso por rol y un asistente que responde con datos reales."
        />
        <meta property="og:type" content="website" />
        <meta name="theme-color" content="#0a161e" />
    </Head>

    <div
        ref="root"
        class="min-h-screen bg-white text-slate-900 antialiased"
        :class="{ 'reveal-ready': revealReady }"
    >
        <a
            href="#contenido"
            class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-slate-900"
            >Saltar al contenido</a
        >

        <!-- Barra superior -->
        <header
            class="sticky top-0 z-40 border-b border-white/5 bg-[#0a161e]/90 text-white backdrop-blur"
        >
            <nav
                class="mx-auto flex h-16 max-w-6xl items-center justify-between px-6"
                aria-label="Principal"
            >
                <Link
                    href="/"
                    class="flex items-baseline gap-1.5"
                    aria-label="NexusERP, inicio"
                >
                    <span class="text-xl font-semibold tracking-tight"
                        >Nexus</span
                    >
                    <span
                        class="text-xs font-semibold tracking-[0.12em] text-[#23c6c8]"
                        >ERP</span
                    >
                </Link>

                <ul class="hidden items-center gap-8 text-sm md:flex">
                    <li v-for="link in navLinks" :key="link.id">
                        <a
                            :href="`#${link.id}`"
                            class="text-[#aabec9] transition-colors hover:text-white"
                            @click.prevent="goTo(link.id)"
                            >{{ link.label }}</a
                        >
                    </li>
                </ul>

                <div class="flex items-center gap-3">
                    <Link
                        v-if="isLoggedIn"
                        :href="appHome()"
                        class="rounded-md bg-[#23c6c8] px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-[#1eb1b3]"
                        >Ir al dashboard</Link
                    >
                    <Link
                        v-else
                        :href="login()"
                        class="rounded-md bg-[#23c6c8] px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-[#1eb1b3]"
                        >Entrar</Link
                    >
                    <button
                        type="button"
                        class="flex size-10 items-center justify-center rounded-md text-white hover:bg-white/10 md:hidden"
                        :aria-expanded="menuOpen"
                        aria-controls="menu-movil"
                        :aria-label="menuOpen ? 'Cerrar menú' : 'Abrir menú'"
                        @click="menuOpen = !menuOpen"
                    >
                        <X v-if="menuOpen" class="size-5" />
                        <Menu v-else class="size-5" />
                    </button>
                </div>
            </nav>

            <div
                v-show="menuOpen"
                id="menu-movil"
                class="border-t border-white/5 bg-[#0a161e] md:hidden"
            >
                <ul class="mx-auto max-w-6xl space-y-1 px-6 py-4">
                    <li v-for="link in navLinks" :key="link.id">
                        <a
                            :href="`#${link.id}`"
                            class="block rounded-md px-3 py-3 text-sm font-medium text-[#dbe6ec] hover:bg-white/5"
                            @click.prevent="goTo(link.id)"
                            >{{ link.label }}</a
                        >
                    </li>
                </ul>
            </div>
        </header>

        <main id="contenido">
            <!-- Hero -->
            <section
                class="hero relative overflow-hidden bg-[#0a161e] text-white"
                aria-labelledby="hero-title"
            >
                <div
                    class="hero-grid pointer-events-none absolute inset-0"
                    aria-hidden="true"
                />
                <div
                    class="pointer-events-none absolute -top-40 -right-20 h-[560px] w-[560px] rounded-full bg-[#23c6c8]/15 blur-3xl"
                    aria-hidden="true"
                />
                <div
                    class="pointer-events-none absolute -bottom-52 -left-24 h-[420px] w-[420px] rounded-full bg-[#139b9e]/10 blur-3xl"
                    aria-hidden="true"
                />

                <div
                    class="relative mx-auto grid max-w-6xl gap-16 px-6 pt-16 pb-24 lg:grid-cols-[1fr_1.05fr] lg:items-center lg:pt-24 lg:pb-32"
                >
                    <div data-reveal>
                        <p
                            class="mb-6 inline-flex items-center gap-2 rounded-full border border-[#23c6c8]/30 bg-[#23c6c8]/10 px-3.5 py-1.5 text-xs font-semibold text-[#5eead4]"
                        >
                            <span class="size-1.5 rounded-full bg-[#23c6c8]" />
                            CRM · Pre-nómina · Nexus IA
                        </p>
                        <h1
                            id="hero-title"
                            class="text-[40px] leading-[1.06] font-semibold tracking-tight text-balance md:text-[58px]"
                        >
                            Tus leads de Meta, tus asistencias y tu nómina,
                            <span class="hero-accent">en un solo lugar.</span>
                        </h1>
                        <p
                            class="mt-6 max-w-xl text-lg leading-8 text-[#aabec9]"
                        >
                            NexusERP conecta la operación comercial con la de
                            recursos humanos. Cada área ve lo que le
                            corresponde, y Nexus, el asistente, responde con los
                            datos reales de tu empresa.
                        </p>

                        <div class="mt-10 flex flex-wrap items-center gap-5">
                            <Link
                                v-if="isLoggedIn"
                                :href="appHome()"
                                class="group inline-flex items-center gap-2 rounded-md bg-[#23c6c8] px-6 py-3.5 text-sm font-semibold text-white shadow-lg shadow-[#23c6c8]/20 transition-colors hover:bg-[#1eb1b3]"
                            >
                                Ir al dashboard
                                <ArrowRight
                                    class="size-4 transition-transform group-hover:translate-x-0.5"
                                />
                            </Link>
                            <Link
                                v-else
                                :href="login()"
                                class="group inline-flex items-center gap-2 rounded-md bg-[#23c6c8] px-6 py-3.5 text-sm font-semibold text-white shadow-lg shadow-[#23c6c8]/20 transition-colors hover:bg-[#1eb1b3]"
                            >
                                Entrar a NexusERP
                                <ArrowRight
                                    class="size-4 transition-transform group-hover:translate-x-0.5"
                                />
                            </Link>
                            <a
                                href="#modulos"
                                class="text-sm font-semibold text-[#aabec9] transition-colors hover:text-white"
                                @click.prevent="goTo('modulos')"
                                >Conocer los módulos</a
                            >
                        </div>

                        <dl
                            class="mt-14 grid max-w-md grid-cols-3 gap-6 border-t border-white/10 pt-8"
                        >
                            <div>
                                <dt class="text-xs text-[#6f8a99]">Áreas</dt>
                                <dd class="mt-1 text-2xl font-semibold">3</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-[#6f8a99]">
                                    Roles de acceso
                                </dt>
                                <dd class="mt-1 text-2xl font-semibold">4</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-[#6f8a99]">
                                    Estados de periodo
                                </dt>
                                <dd class="mt-1 text-2xl font-semibold">4</dd>
                            </div>
                        </dl>
                    </div>

                    <!-- Maqueta del dashboard -->
                    <div class="relative" data-reveal style="--d: 120ms">
                        <div
                            class="overflow-hidden rounded-2xl border border-white/10 bg-[#0f1f2a] shadow-2xl shadow-black/40"
                            role="img"
                            aria-label="Vista ilustrativa del dashboard de NexusERP con indicadores de leads, campañas, empleados y periodo de pre-nómina"
                        >
                            <div
                                class="flex items-center gap-2 border-b border-white/10 px-4 py-3"
                            >
                                <span
                                    class="size-2.5 rounded-full bg-white/15"
                                />
                                <span
                                    class="size-2.5 rounded-full bg-white/15"
                                />
                                <span
                                    class="size-2.5 rounded-full bg-white/15"
                                />
                                <span class="ml-3 text-xs text-[#6f8a99]"
                                    >NexusERP · Dashboard</span
                                >
                            </div>

                            <div class="space-y-4 p-5">
                                <div
                                    class="grid grid-cols-2 gap-3 sm:grid-cols-4"
                                >
                                    <div class="rounded-xl bg-[#0a161e] p-3.5">
                                        <p class="text-[11px] text-[#6f8a99]">
                                            Leads de Meta
                                        </p>
                                        <p class="mt-1 text-xl font-semibold">
                                            38
                                        </p>
                                    </div>
                                    <div class="rounded-xl bg-[#0a161e] p-3.5">
                                        <p class="text-[11px] text-[#6f8a99]">
                                            Campañas
                                        </p>
                                        <p class="mt-1 text-xl font-semibold">
                                            6
                                        </p>
                                    </div>
                                    <div class="rounded-xl bg-[#0a161e] p-3.5">
                                        <p class="text-[11px] text-[#6f8a99]">
                                            Empleados
                                        </p>
                                        <p class="mt-1 text-xl font-semibold">
                                            42
                                        </p>
                                    </div>
                                    <div class="rounded-xl bg-[#0a161e] p-3.5">
                                        <p class="text-[11px] text-[#6f8a99]">
                                            Periodo
                                        </p>
                                        <p
                                            class="mt-1 text-sm font-semibold text-[#5eead4]"
                                        >
                                            En Revisión
                                        </p>
                                    </div>
                                </div>

                                <div class="rounded-xl bg-[#0a161e] p-4">
                                    <div
                                        class="flex items-center justify-between"
                                    >
                                        <p
                                            class="text-xs font-medium text-[#dbe6ec]"
                                        >
                                            Leads por día
                                        </p>
                                        <p class="text-[11px] text-[#6f8a99]">
                                            Últimos 7 días
                                        </p>
                                    </div>
                                    <div
                                        class="mt-4 flex h-28 items-end gap-2.5"
                                    >
                                        <div
                                            v-for="(value, i) in leadBars"
                                            :key="i"
                                            class="bar flex-1 rounded-t-md bg-gradient-to-t from-[#139b9e] to-[#23c6c8]"
                                            :style="{
                                                height: `${(value / maxBar) * 100}%`,
                                                '--i': i,
                                            }"
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Tarjeta flotante del asistente -->
                        <div
                            class="float-card absolute -bottom-8 -left-4 max-w-[260px] rounded-xl border border-white/10 bg-[#13293a] p-4 shadow-xl shadow-black/40 sm:-left-10"
                        >
                            <div class="flex items-center gap-2.5">
                                <span
                                    class="flex size-7 items-center justify-center rounded-full bg-[#23c6c8] text-[11px] font-bold text-white"
                                    >N</span
                                >
                                <p class="text-xs font-semibold">Nexus</p>
                            </div>
                            <p class="mt-2.5 text-xs leading-5 text-[#dbe6ec]">
                                Generé el reporte de leads de la semana.
                            </p>
                            <div
                                class="mt-3 flex items-center gap-2 rounded-lg bg-[#0a161e] px-3 py-2 text-[11px] text-[#aabec9]"
                            >
                                <FileText class="size-4 text-[#23c6c8]" />
                                reporte-leads.pdf
                            </div>
                        </div>
                        <p
                            class="mt-14 text-center text-[11px] text-[#6f8a99] lg:mt-12"
                        >
                            Vista ilustrativa con datos de ejemplo.
                        </p>
                    </div>
                </div>
            </section>

            <!-- Garantías -->
            <section
                class="border-b border-slate-200 bg-white"
                aria-label="Garantías del sistema"
            >
                <ul class="mx-auto grid max-w-6xl md:grid-cols-4">
                    <li
                        v-for="(item, i) in guarantees"
                        :key="item.title"
                        class="flex gap-4 border-slate-200 px-6 py-8 md:border-r md:last:border-r-0"
                        data-reveal
                        :style="{ '--d': `${i * 80}ms` }"
                    >
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-[#e6f7f7] text-[#139b9e]"
                        >
                            <component :is="item.icon" class="size-5" />
                        </span>
                        <div>
                            <p class="text-sm font-semibold">
                                {{ item.title }}
                            </p>
                            <p class="mt-1 text-sm leading-6 text-slate-500">
                                {{ item.text }}
                            </p>
                        </div>
                    </li>
                </ul>
            </section>

            <!-- Módulos -->
            <section
                id="modulos"
                class="scroll-mt-16 bg-[#f2f6f8] py-24"
                aria-labelledby="modulos-title"
            >
                <div class="mx-auto max-w-6xl px-6">
                    <div data-reveal>
                        <p
                            class="text-xs font-semibold tracking-[0.14em] text-[#139b9e] uppercase"
                        >
                            Módulos
                        </p>
                        <h2
                            id="modulos-title"
                            class="mt-3 max-w-2xl text-3xl font-semibold tracking-tight text-balance md:text-4xl"
                        >
                            Tres áreas, un solo registro de cada cliente y cada
                            empleado.
                        </h2>
                    </div>

                    <div
                        class="mt-10 inline-flex flex-wrap gap-1 rounded-xl border border-slate-200 bg-white p-1.5"
                        role="tablist"
                        aria-label="Módulos de NexusERP"
                        data-reveal
                    >
                        <button
                            v-for="(mod, index) in modules"
                            :id="`tab-${mod.id}`"
                            :key="mod.id"
                            type="button"
                            role="tab"
                            :aria-selected="activeTab === mod.id"
                            :aria-controls="`panel-${mod.id}`"
                            :tabindex="activeTab === mod.id ? 0 : -1"
                            class="flex items-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold transition-colors"
                            :class="
                                activeTab === mod.id
                                    ? 'bg-[#0a161e] text-white'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                            "
                            @click="activeTab = mod.id"
                            @keydown="onTabKeydown($event, index)"
                        >
                            <component :is="mod.icon" class="size-4" />
                            {{ mod.tab }}
                        </button>
                    </div>

                    <div
                        :id="`panel-${activeModule.id}`"
                        :key="activeModule.id"
                        role="tabpanel"
                        :aria-labelledby="`tab-${activeModule.id}`"
                        class="panel mt-6 grid gap-10 rounded-2xl border border-slate-200 bg-white p-8 md:p-10 lg:grid-cols-[0.9fr_1.1fr]"
                    >
                        <div>
                            <p
                                class="text-xs font-semibold tracking-[0.14em] text-[#139b9e] uppercase"
                            >
                                {{ activeModule.eyebrow }}
                            </p>
                            <h3
                                class="mt-3 text-2xl leading-snug font-semibold tracking-tight text-balance"
                            >
                                {{ activeModule.title }}
                            </h3>
                            <p
                                class="mt-4 text-[15px] leading-7 text-slate-600"
                            >
                                {{ activeModule.text }}
                            </p>
                            <ul class="mt-6 space-y-3">
                                <li
                                    v-for="point in activeModule.points"
                                    :key="point"
                                    class="flex items-start gap-3 text-sm text-slate-700"
                                >
                                    <span
                                        class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-[#23c6c8] text-white"
                                    >
                                        <Check
                                            class="size-3"
                                            :stroke-width="3"
                                        />
                                    </span>
                                    {{ point }}
                                </li>
                            </ul>
                        </div>

                        <!-- Maqueta: CRM -->
                        <div
                            v-if="activeModule.id === 'crm'"
                            class="self-center rounded-xl border border-slate-200 bg-[#f8fbfc] p-5"
                            role="img"
                            aria-label="Vista ilustrativa de leads recientes importados desde Meta"
                        >
                            <div class="flex items-center justify-between">
                                <p class="text-sm font-semibold">
                                    Leads recientes
                                </p>
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-[#23c6c8] px-3 py-1.5 text-xs font-semibold text-white"
                                >
                                    <Upload class="size-3.5" />
                                    Importar leads ahora
                                </span>
                            </div>
                            <ul
                                class="mt-4 divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white"
                            >
                                <li
                                    v-for="lead in sampleLeads"
                                    :key="lead.name"
                                    class="flex items-center justify-between gap-3 px-4 py-3"
                                >
                                    <div class="min-w-0">
                                        <p
                                            class="truncate text-sm font-semibold"
                                        >
                                            {{ lead.name }}
                                        </p>
                                        <p
                                            class="truncate text-xs text-slate-500"
                                        >
                                            {{ lead.campaign }}
                                        </p>
                                    </div>
                                    <div class="shrink-0 text-right">
                                        <span
                                            class="rounded-full bg-blue-50 px-2.5 py-0.5 text-[11px] font-semibold text-blue-700"
                                            >Meta</span
                                        >
                                        <p
                                            class="mt-1 text-[11px] text-slate-400"
                                        >
                                            {{ lead.when }}
                                        </p>
                                    </div>
                                </li>
                            </ul>
                            <p class="mt-3 text-[11px] text-slate-400">
                                Vista ilustrativa con datos de ejemplo.
                            </p>
                        </div>

                        <!-- Maqueta: pre-nómina -->
                        <div
                            v-else-if="activeModule.id === 'payroll'"
                            class="self-center rounded-xl border border-slate-200 bg-[#f8fbfc] p-5"
                            role="img"
                            aria-label="Vista ilustrativa de un periodo de pre-nómina con sus estados y empleados"
                        >
                            <p class="text-sm font-semibold">
                                Periodo de pre-nómina
                            </p>
                            <ol class="mt-4 flex items-center gap-1.5">
                                <li
                                    v-for="(state, i) in periodStates"
                                    :key="state"
                                    class="flex-1 rounded-md px-1 py-2 text-center text-[11px] font-semibold"
                                    :class="
                                        i === 1
                                            ? 'bg-[#0a161e] text-white'
                                            : i < 1
                                              ? 'bg-[#d7f3f3] text-[#0e7f82]'
                                              : 'bg-slate-100 text-slate-400'
                                    "
                                >
                                    {{ state }}
                                </li>
                            </ol>
                            <ul
                                class="mt-4 divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white"
                            >
                                <li
                                    v-for="row in sampleRows"
                                    :key="row.name"
                                    class="flex items-center justify-between gap-3 px-4 py-3"
                                >
                                    <div>
                                        <p class="text-sm font-semibold">
                                            {{ row.name }}
                                        </p>
                                        <p class="text-xs text-slate-500">
                                            {{ row.area }}
                                        </p>
                                    </div>
                                    <span
                                        class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                                        :class="
                                            row.status === 'Correcto'
                                                ? 'bg-emerald-50 text-emerald-700'
                                                : 'bg-amber-50 text-amber-700'
                                        "
                                        >{{ row.status }}</span
                                    >
                                </li>
                            </ul>
                            <p class="mt-3 text-[11px] text-slate-400">
                                Vista ilustrativa con datos de ejemplo.
                            </p>
                        </div>

                        <!-- Maqueta: Nexus IA -->
                        <div
                            v-else
                            class="self-center rounded-xl border border-slate-200 bg-[#f8fbfc] p-5"
                            role="img"
                            aria-label="Vista ilustrativa de una conversación con Nexus que genera un reporte en PDF"
                        >
                            <div class="space-y-3 text-sm">
                                <div
                                    class="ml-auto max-w-[85%] rounded-xl bg-[#0a161e] px-4 py-3 text-white"
                                >
                                    Hazme un reporte de las asistencias del
                                    periodo actual.
                                </div>
                                <div
                                    class="max-w-[90%] rounded-xl border border-slate-200 bg-white px-4 py-3 text-slate-700"
                                >
                                    Listo. Revisé el periodo y preparé el
                                    reporte con una gráfica por área.
                                    <div
                                        class="mt-3 flex items-center gap-3 rounded-lg bg-[#f2f6f8] px-3 py-2.5"
                                    >
                                        <span
                                            class="flex size-9 items-center justify-center rounded-md bg-[#23c6c8] text-white"
                                        >
                                            <FileText class="size-4" />
                                        </span>
                                        <div>
                                            <p class="text-xs font-semibold">
                                                reporte-asistencias.pdf
                                            </p>
                                            <p
                                                class="text-[11px] text-slate-500"
                                            >
                                                Reporte con gráficas
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                <div
                                    class="flex items-center gap-2 text-xs text-slate-500"
                                >
                                    <Smartphone class="size-4 text-[#139b9e]" />
                                    También disponible desde WhatsApp, una vez
                                    vinculado.
                                </div>
                            </div>
                            <p class="mt-3 text-[11px] text-slate-400">
                                Vista ilustrativa con datos de ejemplo.
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Flujo de pre-nómina -->
            <section
                id="nomina"
                class="scroll-mt-16 bg-white py-24"
                aria-labelledby="nomina-title"
            >
                <div class="mx-auto max-w-6xl px-6">
                    <div data-reveal>
                        <p
                            class="text-xs font-semibold tracking-[0.14em] text-[#139b9e] uppercase"
                        >
                            Pre-nómina
                        </p>
                        <h2
                            id="nomina-title"
                            class="mt-3 max-w-2xl text-3xl font-semibold tracking-tight text-balance md:text-4xl"
                        >
                            Un periodo tiene un camino claro, desde abrirlo
                            hasta cerrarlo.
                        </h2>
                    </div>

                    <ol class="relative mt-14 grid gap-6 md:grid-cols-4">
                        <li
                            v-for="(item, i) in payrollFlow"
                            :key="item.step"
                            class="relative rounded-2xl border border-slate-200 bg-white p-6 transition-shadow hover:shadow-lg hover:shadow-slate-200/70"
                            data-reveal
                            :style="{ '--d': `${i * 90}ms` }"
                        >
                            <div class="flex items-center justify-between">
                                <span
                                    class="text-sm font-semibold text-[#23c6c8]"
                                    >{{ item.step }}</span
                                >
                                <span
                                    class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600"
                                    >{{ item.state }}</span
                                >
                            </div>
                            <p class="mt-5 text-lg font-semibold">
                                {{ item.title }}
                            </p>
                            <p class="mt-2 text-sm leading-6 text-slate-600">
                                {{ item.text }}
                            </p>
                        </li>
                    </ol>
                </div>
            </section>

            <!-- Accesos -->
            <section
                id="accesos"
                class="scroll-mt-16 border-t border-slate-200 bg-[#f2f6f8] py-24"
                aria-labelledby="accesos-title"
            >
                <div class="mx-auto max-w-6xl px-6">
                    <div
                        class="grid gap-10 lg:grid-cols-[0.8fr_1.2fr] lg:items-end"
                        data-reveal
                    >
                        <div>
                            <p
                                class="text-xs font-semibold tracking-[0.14em] text-[#139b9e] uppercase"
                            >
                                Accesos
                            </p>
                            <h2
                                id="accesos-title"
                                class="mt-3 text-3xl font-semibold tracking-tight text-balance md:text-4xl"
                            >
                                Cada rol ve lo que necesita, nada más.
                            </h2>
                        </div>
                        <p class="text-[15px] leading-7 text-slate-600">
                            Las vistas, las rutas y los datos se filtran por
                            rol. Si alguien de Marketing intenta abrir
                            pre-nómina, el sistema no se lo permite. El
                            dashboard es común para todos.
                        </p>
                    </div>

                    <div
                        class="mt-12 overflow-x-auto rounded-2xl border border-slate-200 bg-white"
                        data-reveal
                    >
                        <table class="w-full min-w-[640px] text-left text-sm">
                            <thead>
                                <tr
                                    class="border-b border-slate-200 text-xs text-slate-500"
                                >
                                    <th
                                        scope="col"
                                        class="px-6 py-4 font-semibold"
                                    >
                                        Rol
                                    </th>
                                    <th
                                        v-for="col in accessColumns"
                                        :key="col"
                                        scope="col"
                                        class="px-4 py-4 text-center font-semibold"
                                    >
                                        {{ col }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="row in accessRows" :key="row.role">
                                    <th
                                        scope="row"
                                        class="px-6 py-4 font-normal"
                                    >
                                        <p class="font-semibold text-slate-900">
                                            {{ row.role }}
                                        </p>
                                        <p class="text-xs text-slate-500">
                                            {{ row.hint }}
                                        </p>
                                    </th>
                                    <td
                                        v-for="(allowed, i) in row.access"
                                        :key="i"
                                        class="px-4 py-4 text-center"
                                    >
                                        <span
                                            v-if="allowed"
                                            class="inline-flex size-6 items-center justify-center rounded-full bg-[#23c6c8] text-white"
                                        >
                                            <Check
                                                class="size-3.5"
                                                :stroke-width="3"
                                            />
                                            <span class="sr-only"
                                                >Tiene acceso</span
                                            >
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex text-slate-300"
                                        >
                                            <Minus class="size-4" />
                                            <span class="sr-only"
                                                >Sin acceso</span
                                            >
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- Preguntas -->
            <section
                id="preguntas"
                class="scroll-mt-16 bg-white py-24"
                aria-labelledby="preguntas-title"
            >
                <div
                    class="mx-auto grid max-w-6xl gap-12 px-6 lg:grid-cols-[0.8fr_1.2fr]"
                >
                    <div data-reveal>
                        <p
                            class="text-xs font-semibold tracking-[0.14em] text-[#139b9e] uppercase"
                        >
                            Preguntas
                        </p>
                        <h2
                            id="preguntas-title"
                            class="mt-3 text-3xl font-semibold tracking-tight text-balance md:text-4xl"
                        >
                            Lo que suelen preguntar antes de entrar.
                        </h2>
                    </div>

                    <div
                        class="divide-y divide-slate-200 border-y border-slate-200"
                        data-reveal
                    >
                        <details
                            v-for="item in faqs"
                            :key="item.q"
                            class="faq group py-5"
                        >
                            <summary
                                class="flex cursor-pointer list-none items-center justify-between gap-4 text-left text-base font-semibold text-slate-900"
                            >
                                {{ item.q }}
                                <ChevronDown
                                    class="size-5 shrink-0 text-slate-400 transition-transform group-open:rotate-180"
                                />
                            </summary>
                            <p
                                class="mt-3 pr-8 text-[15px] leading-7 text-slate-600"
                            >
                                {{ item.a }}
                            </p>
                        </details>
                    </div>
                </div>
            </section>

            <!-- Cierre -->
            <section
                class="relative overflow-hidden bg-[#0a161e] py-20 text-white"
                aria-labelledby="cta-title"
            >
                <div
                    class="hero-grid pointer-events-none absolute inset-0 opacity-60"
                    aria-hidden="true"
                />
                <div
                    class="relative mx-auto flex max-w-6xl flex-col items-start justify-between gap-8 px-6 md:flex-row md:items-center"
                    data-reveal
                >
                    <div>
                        <h2
                            id="cta-title"
                            class="text-3xl font-semibold tracking-tight text-balance md:text-4xl"
                        >
                            ¿Tu equipo ya tiene cuenta?
                        </h2>
                        <p class="mt-3 max-w-xl text-[#aabec9]">
                            Entra con el correo que te dio tu administrador. Si
                            todavía no tienes acceso, pídele una invitación.
                        </p>
                    </div>
                    <Link
                        v-if="isLoggedIn"
                        :href="appHome()"
                        class="group inline-flex shrink-0 items-center gap-2 rounded-md bg-[#23c6c8] px-6 py-3.5 text-sm font-semibold text-white transition-colors hover:bg-[#1eb1b3]"
                    >
                        Ir al dashboard
                        <ArrowRight
                            class="size-4 transition-transform group-hover:translate-x-0.5"
                        />
                    </Link>
                    <Link
                        v-else
                        :href="login()"
                        class="group inline-flex shrink-0 items-center gap-2 rounded-md bg-[#23c6c8] px-6 py-3.5 text-sm font-semibold text-white transition-colors hover:bg-[#1eb1b3]"
                    >
                        Entrar a NexusERP
                        <ArrowRight
                            class="size-4 transition-transform group-hover:translate-x-0.5"
                        />
                    </Link>
                </div>
            </section>
        </main>

        <footer class="border-t border-white/5 bg-[#0a161e] text-[#6f8a99]">
            <div
                class="mx-auto flex max-w-6xl flex-col gap-6 px-6 py-10 text-sm md:flex-row md:items-center md:justify-between"
            >
                <div>
                    <p class="flex items-baseline gap-1.5 text-white">
                        <span class="text-lg font-semibold tracking-tight"
                            >Nexus</span
                        >
                        <span
                            class="text-[11px] font-semibold tracking-[0.12em] text-[#23c6c8]"
                            >ERP</span
                        >
                    </p>
                    <p class="mt-1 text-xs">
                        Gestión empresarial en un solo lugar.
                    </p>
                </div>
                <ul class="flex flex-wrap gap-x-6 gap-y-2">
                    <li v-for="link in navLinks" :key="link.id">
                        <a
                            :href="`#${link.id}`"
                            class="transition-colors hover:text-white"
                            @click.prevent="goTo(link.id)"
                            >{{ link.label }}</a
                        >
                    </li>
                </ul>
            </div>
        </footer>
    </div>
</template>

<style scoped>
.hero-grid {
    background-image:
        linear-gradient(to right, rgb(255 255 255 / 0.04) 1px, transparent 1px),
        linear-gradient(to bottom, rgb(255 255 255 / 0.04) 1px, transparent 1px);
    background-size: 48px 48px;
    mask-image: radial-gradient(ellipse at 50% 30%, black 30%, transparent 75%);
}

.hero-accent {
    background: linear-gradient(90deg, #23c6c8, #5eead4);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}

.reveal-ready [data-reveal] {
    opacity: 0;
    transform: translateY(18px);
    transition:
        opacity 0.6s ease,
        transform 0.6s ease;
    transition-delay: var(--d, 0ms);
}

.reveal-ready [data-reveal].is-visible {
    opacity: 1;
    transform: none;
}

.bar {
    transform-origin: bottom;
    animation: grow 0.8s cubic-bezier(0.22, 1, 0.36, 1) both;
    animation-delay: calc(var(--i, 0) * 70ms + 300ms);
}

.float-card {
    animation: float 6s ease-in-out infinite;
}

.panel {
    animation: panel-in 0.35s ease both;
}

.faq summary::-webkit-details-marker {
    display: none;
}

@keyframes grow {
    from {
        transform: scaleY(0);
    }
    to {
        transform: scaleY(1);
    }
}

@keyframes float {
    0%,
    100% {
        transform: translateY(0);
    }
    50% {
        transform: translateY(-6px);
    }
}

@keyframes panel-in {
    from {
        opacity: 0;
        transform: translateY(8px);
    }
    to {
        opacity: 1;
        transform: none;
    }
}

@media (prefers-reduced-motion: reduce) {
    .reveal-ready [data-reveal] {
        opacity: 1;
        transform: none;
        transition: none;
    }

    .bar,
    .float-card,
    .panel {
        animation: none;
    }
}
</style>
