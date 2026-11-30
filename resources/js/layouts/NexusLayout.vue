<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Bell,
    Bot,
    Briefcase,
    Building2,
    Calendar,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Clock3,
    Contact,
    Globe,
    Layers,
    LayoutDashboard,
    ListChecks,
    MapPinCheck,
    Menu,
    Search,
    Settings,
    Smartphone,
    Store,
    UserRound,
    Users,
    WalletCards,
    X,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import NexusAssistantWidget from '@/components/nexus/NexusAssistantWidget.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { User } from '@/types';
import type { Component } from 'vue';
import NexusViewTransition from '@/components/nexus/NexusViewTransition.vue';

type NavItem = {
    label: string;
    href: string;
    icon: Component;
    roles?: string[];
};

const CRM_ROLES = ['Administrador', 'Marketing'];
const PAYROLL_ROLES = ['Administrador', 'Recursos Humanos'];

type NavSection = {
    key: 'crm' | 'payroll' | 'ai';
    label: string;
    icon: Component;
    items: NavItem[];
    paths: string[];
};

const page = usePage();
const mobileOpen = ref(false);
const sidebarCollapsed = ref(false);
const expandedSections = ref<Record<NavSection['key'], boolean>>({
    crm: true,
    payroll: true,
    ai: true,
});

const user = computed(() => page.props.auth.user as User);
const userName = computed(() => user.value?.name || 'Usuario');
const initials = computed(() =>
    userName.value
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase())
        .join(''),
);

const roleName = computed(
    () => (page.props.auth as { role?: string }).role ?? '',
);
const companyName = computed(
    () => (page.props.auth as { company?: string }).company ?? 'Empresa activa',
);

const companyRfc = computed(
    () => (page.props.auth as { company_rfc?: string | null }).company_rfc,
);

const navSections: NavSection[] = [
    {
        key: 'crm',
        label: 'CRM',
        icon: Contact,
        paths: ['/dashboard', '/crm'],
        items: [
            { label: 'Dashboard', href: '/dashboard', icon: LayoutDashboard },
            {
                label: 'Leads',
                href: '/crm/leads',
                icon: Contact,
                roles: CRM_ROLES,
            },
            {
                label: 'Clientes',
                href: '/crm/clientes',
                icon: Users,
                roles: CRM_ROLES,
            },
            {
                label: 'Campañas',
                href: '/crm/campanas',
                icon: Contact,
                roles: CRM_ROLES,
            },
            {
                label: 'Configuración',
                href: '/crm/configuracion',
                icon: Settings,
                roles: ['Administrador'],
            },
        ],
    },
    {
        key: 'payroll',
        label: 'PRE-NÓMINA',
        icon: WalletCards,
        paths: ['/pre-nomina', '/checadas'],
        items: [
            {
                label: 'Checadas',
                href: '/checadas',
                icon: MapPinCheck,
            },
            {
                label: 'Empleados',
                href: '/pre-nomina/empleados',
                icon: UserRound,
                roles: PAYROLL_ROLES,
            },
            {
                label: 'Asistencias',
                href: '/pre-nomina/asistencias',
                icon: Clock3,
                roles: PAYROLL_ROLES,
            },
            {
                label: 'Pre-nómina',
                href: '/pre-nomina',
                icon: WalletCards,
                roles: PAYROLL_ROLES,
            },
            {
                label: 'Áreas',
                href: '/pre-nomina/catalogos/areas',
                icon: Layers,
            },
            {
                label: 'Puestos',
                href: '/pre-nomina/catalogos/puestos',
                icon: Briefcase,
            },
            {
                label: 'Frecuencias',
                href: '/pre-nomina/catalogos/frecuencias',
                icon: Calendar,
            },
            {
                label: 'Conceptos',
                href: '/pre-nomina/catalogos/conceptos',
                icon: ListChecks,
            },
            {
                label: 'Nacionalidades',
                href: '/pre-nomina/catalogos/nacionalidades',
                icon: Globe,
            },
            {
                label: 'Tipos de negocio',
                href: '/pre-nomina/catalogos/tipos-negocio',
                icon: Store,
            },
        ],
    },
    {
        key: 'ai',
        label: 'NEXUS IA',
        icon: Bot,
        paths: ['/ia'],
        items: [
            { label: 'Asistente', href: '/ia/asistente', icon: Bot },
            { label: 'WhatsApp', href: '/ia/whatsapp', icon: Smartphone },
        ],
    },
];

// Secciones y ítems que el rol actual puede ver. Un ítem sin `roles` es visible para todos.
const visibleNavSections = computed<NavSection[]>(() =>
    navSections
        .map((section) => ({
            ...section,
            items: section.items.filter(
                (item) => !item.roles || item.roles.includes(roleName.value),
            ),
        }))
        .filter((section) => section.items.length > 0),
);

const searchQuery = ref('');
const searchFocused = ref(false);
const searchInput = ref<HTMLInputElement | null>(null);

const searchCatalog = computed(() => {
    const canViewCrm = ['Administrador', 'Marketing'].includes(roleName.value);

    return visibleNavSections.value.flatMap((section) => {
        let items = section.items;

        if (section.key === 'crm') {
            items = items.filter(
                (item) =>
                    item.href === '/dashboard' ||
                    (canViewCrm &&
                        (item.href !== '/crm/configuracion' ||
                            roleName.value === 'Administrador')),
            );
        }

        return items.map((item) => ({
            ...item,
            module:
                section.key === 'crm' && !canViewCrm ? 'Inicio' : section.label,
        }));
    });
});

const normalizeSearch = (value: string): string =>
    value
        .toLowerCase()
        .normalize('NFD')
        .replace(/\p{M}/gu, '')
        .replace(/[^\p{L}\p{N}]+/gu, ' ')
        .trim();

const searchResults = computed(() => {
    const query = normalizeSearch(searchQuery.value);
    if (!query) return [];

    const words = query.split(' ');
    const matches = (text: string) =>
        words.every((word) => text.includes(word));
    const relevance = (label: string) => {
        const title = normalizeSearch(label);
        return title === query ? 2 : Number(matches(title));
    };

    return searchCatalog.value
        .filter((item) =>
            matches(normalizeSearch(`${item.label} ${item.module}`)),
        )
        .sort((a, b) => relevance(b.label) - relevance(a.label));
});

const showSearchResults = computed(
    () => searchFocused.value && normalizeSearch(searchQuery.value) !== '',
);

function closeSearch(): void {
    searchFocused.value = false;
    searchQuery.value = '';
}

function openFirstSearchResult(): void {
    const result = searchResults.value[0];
    if (result) {
        closeSearch();
        router.visit(result.href);
    }
}

function onSearchFocusOut(event: FocusEvent): void {
    if (
        event.currentTarget instanceof HTMLElement &&
        !event.currentTarget.contains(event.relatedTarget as Node | null)
    ) {
        searchFocused.value = false;
    }
}

function dismissSearch(): void {
    searchInput.value?.focus();
    closeSearch();
}

const currentPath = computed(() => page.url.split('?')[0]);
const routeTransitionDirection = ref<'up' | 'down' | 'left' | 'right'>('up');

const routeOrder = [
    '/dashboard',
    '/crm/leads',
    '/crm/clientes',
    '/crm/configuracion',
    '/checadas',
    '/pre-nomina/empleados',
    '/pre-nomina/asistencias',
    '/pre-nomina',
    '/pre-nomina/catalogos/areas',
    '/pre-nomina/catalogos/puestos',
    '/pre-nomina/catalogos/frecuencias',
    '/pre-nomina/catalogos/conceptos',
    '/pre-nomina/catalogos/nacionalidades',
    '/pre-nomina/catalogos/tipos-negocio',
];

watch(currentPath, (newPath, oldPath) => {
    if (!oldPath || newPath === oldPath) {
        return;
    }

    const oldIsPayroll = oldPath.startsWith('/pre-nomina');
    const newIsPayroll = newPath.startsWith('/pre-nomina');

    if (oldIsPayroll !== newIsPayroll) {
        routeTransitionDirection.value = newIsPayroll ? 'left' : 'right';
        return;
    }

    const oldIdx = routeOrder.findIndex((p) =>
        p === '/dashboard' || p === '/pre-nomina'
            ? oldPath === p
            : oldPath.startsWith(p),
    );
    const newIdx = routeOrder.findIndex((p) =>
        p === '/dashboard' || p === '/pre-nomina'
            ? newPath === p
            : newPath.startsWith(p),
    );

    if (oldIdx !== -1 && newIdx !== -1) {
        routeTransitionDirection.value = newIdx > oldIdx ? 'up' : 'down';
    } else {
        routeTransitionDirection.value = 'up';
    }
});

// La pantalla del asistente ocupa toda la ventana (sin márgenes) y, al ser el chat
// completo, el círculo flotante de Nexus se oculta en ella.
const isAssistantPage = computed(() => currentPath.value === '/ia/asistente');
const showAssistantWidget = computed(() => !isAssistantPage.value);

const isActive = (href: string): boolean => {
    if (href === '/dashboard' || href === '/pre-nomina') {
        return currentPath.value === href;
    }

    return (
        currentPath.value === href || currentPath.value.startsWith(href + '/')
    );
};

const isSectionActive = (section: NavSection): boolean =>
    section.paths.some((path) =>
        path === '/dashboard'
            ? currentPath.value === path
            : currentPath.value === path ||
              currentPath.value.startsWith(path + '/'),
    );

const closeMobile = (): void => {
    mobileOpen.value = false;
};

const toggleSidebar = (): void => {
    sidebarCollapsed.value = !sidebarCollapsed.value;
};

const toggleSection = (section: NavSection): void => {
    expandedSections.value[section.key] = !expandedSections.value[section.key];
};

onMounted(() => {
    sidebarCollapsed.value =
        localStorage.getItem('nexus-sidebar-collapsed') === 'true';

    const storedSections = localStorage.getItem('nexus-sidebar-sections');
    if (storedSections) {
        try {
            expandedSections.value = {
                ...expandedSections.value,
                ...(JSON.parse(storedSections) as Partial<
                    Record<NavSection['key'], boolean>
                >),
            };
        } catch {
            localStorage.removeItem('nexus-sidebar-sections');
        }
    }
});

watch(sidebarCollapsed, (collapsed) => {
    localStorage.setItem('nexus-sidebar-collapsed', String(collapsed));
});

watch(
    expandedSections,
    (sections) => {
        localStorage.setItem(
            'nexus-sidebar-sections',
            JSON.stringify(sections),
        );
    },
    { deep: true },
);
</script>

<template>
    <div class="min-h-screen bg-[#f6f8fa] text-slate-900">
        <div
            v-if="mobileOpen"
            class="fixed inset-0 z-40 bg-slate-950/40 backdrop-blur-[2px] lg:hidden"
            @click="closeMobile"
        />

        <aside
            class="fixed inset-y-0 left-0 z-50 flex w-[232px] flex-col bg-[#0a161e] text-white shadow-2xl shadow-slate-950/10 transition-[width,transform] duration-300 ease-out motion-reduce:transition-none lg:translate-x-0"
            :class="[
                mobileOpen ? 'translate-x-0' : '-translate-x-full',
                sidebarCollapsed ? 'lg:w-[72px]' : 'lg:w-[232px]',
            ]"
        >
            <div
                class="flex h-16 items-center justify-between gap-2"
                :class="
                    sidebarCollapsed ? 'px-5 lg:justify-center lg:px-2' : 'px-5'
                "
            >
                <Link
                    href="/dashboard"
                    class="group inline-flex items-baseline gap-1"
                    :class="sidebarCollapsed ? 'lg:hidden' : ''"
                    @click="closeMobile"
                >
                    <span
                        class="text-[19px] font-semibold tracking-tight group-hover:text-slate-100"
                        :class="sidebarCollapsed ? 'lg:hidden' : ''"
                    >
                        Nexus
                    </span>
                    <span
                        class="text-xs font-semibold tracking-[0.08em] text-[#23c6c8]"
                        :class="sidebarCollapsed ? 'lg:hidden' : ''"
                    >
                        ERP
                    </span>
                </Link>

                <button
                    type="button"
                    class="hidden size-8 items-center justify-center rounded-lg text-[#96acb9] transition hover:bg-white/[0.06] hover:text-white lg:flex"
                    :aria-label="
                        sidebarCollapsed
                            ? 'Expandir barra lateral'
                            : 'Contraer barra lateral'
                    "
                    :title="
                        sidebarCollapsed
                            ? 'Expandir barra lateral'
                            : 'Contraer barra lateral'
                    "
                    @click="toggleSidebar"
                >
                    <ChevronRight v-if="sidebarCollapsed" class="size-4" />
                    <ChevronLeft v-else class="size-4" />
                </button>

                <button
                    type="button"
                    class="rounded-md p-1.5 text-slate-400 transition hover:bg-white/5 hover:text-white lg:hidden"
                    aria-label="Cerrar menú"
                    @click="closeMobile"
                >
                    <X class="size-4" />
                </button>
            </div>

            <div
                class="px-5 pb-3 text-[11px] font-semibold tracking-[0.16em] text-[#7497ab]"
                :class="sidebarCollapsed ? 'lg:hidden' : ''"
            >
                OPERACIÓN
            </div>

            <nav
                class="flex-1 overflow-y-auto pb-6"
                :class="sidebarCollapsed ? 'lg:px-2' : 'px-2.5'"
            >
                <div
                    v-for="(section, sectionIndex) in visibleNavSections"
                    :key="section.label"
                    class="space-y-1"
                    :class="sectionIndex > 0 ? 'mt-2' : ''"
                >
                    <button
                        type="button"
                        class="flex h-[38px] w-full items-center gap-3 rounded-[7px] px-2.5 text-left transition-colors"
                        :class="[
                            isSectionActive(section)
                                ? 'bg-[#162732]'
                                : 'hover:bg-white/[0.04]',
                            sidebarCollapsed ? 'lg:justify-center lg:px-0' : '',
                        ]"
                        :title="section.label"
                        :aria-expanded="expandedSections[section.key]"
                        @click="toggleSection(section)"
                    >
                        <component
                            :is="section.icon"
                            class="size-4 shrink-0"
                            :class="
                                isSectionActive(section)
                                    ? 'text-[#23c6c8]'
                                    : 'text-[#96acb9]'
                            "
                        />
                        <span
                            class="text-sm"
                            :class="[
                                isSectionActive(section)
                                    ? 'font-semibold text-white'
                                    : 'font-medium text-[#dce6eb]',
                                sidebarCollapsed ? 'lg:hidden' : '',
                            ]"
                        >
                            {{ section.label }}
                        </span>
                        <component
                            :is="
                                expandedSections[section.key]
                                    ? ChevronDown
                                    : ChevronRight
                            "
                            class="ml-auto size-3.5 shrink-0 text-[#96acb9] transition-transform"
                            :class="sidebarCollapsed ? 'lg:hidden' : ''"
                        />
                    </button>

                    <Transition
                        enter-active-class="transition duration-200 ease-out"
                        enter-from-class="-translate-y-1 opacity-0"
                        enter-to-class="translate-y-0 opacity-100"
                        leave-active-class="transition duration-150 ease-in"
                        leave-from-class="translate-y-0 opacity-100"
                        leave-to-class="-translate-y-1 opacity-0"
                    >
                        <div
                            v-if="expandedSections[section.key]"
                            class="relative ml-[19px] space-y-0.5 border-l border-[#465b68] py-0.5 pl-[13px]"
                            :class="
                                sidebarCollapsed
                                    ? 'lg:ml-0 lg:border-l-0 lg:pl-0'
                                    : ''
                            "
                        >
                            <Link
                                v-for="item in section.items"
                                :key="item.href"
                                :href="item.href"
                                class="group relative flex h-8 items-center gap-2 rounded-md px-2.5 text-[13px] transition-all duration-200 motion-reduce:transition-none"
                                :class="[
                                    isActive(item.href)
                                        ? 'bg-[#162732] font-semibold text-white'
                                        : 'font-medium text-[#96acb9] hover:bg-white/[0.04] hover:text-white',
                                    sidebarCollapsed
                                        ? 'lg:h-[38px] lg:justify-center lg:px-0'
                                        : '',
                                ]"
                                :title="item.label"
                                @click="closeMobile"
                            >
                                <span
                                    class="absolute top-1/2 -left-[14px] h-px w-3 bg-[#465b68]"
                                    :class="sidebarCollapsed ? 'lg:hidden' : ''"
                                />
                                <component
                                    :is="item.icon"
                                    class="size-4 shrink-0 opacity-90"
                                />
                                <span
                                    :class="sidebarCollapsed ? 'lg:hidden' : ''"
                                    >{{ item.label }}</span
                                >
                            </Link>
                        </div>
                    </Transition>
                </div>
            </nav>

            <div
                class="border-t border-[#22333e] py-6"
                :class="sidebarCollapsed ? 'mx-[18px] lg:mx-2' : 'mx-[18px]'"
            >
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            class="flex w-full items-center gap-2.5 rounded-lg p-1.5 text-left transition-colors hover:bg-white/[0.06] focus-visible:ring-2 focus-visible:ring-[#23c6c8]/70 focus-visible:outline-none"
                            :class="sidebarCollapsed ? 'lg:justify-center' : ''"
                            aria-label="Abrir menú de usuario"
                        >
                            <span
                                class="flex size-[34px] shrink-0 items-center justify-center rounded-full bg-[#162732] text-xs font-semibold text-[#23c6c8] ring-1 ring-white/5"
                            >
                                {{ initials }}
                            </span>
                            <span
                                class="min-w-0 flex-1"
                                :class="sidebarCollapsed ? 'lg:hidden' : ''"
                            >
                                <span
                                    class="block truncate text-[13px] font-semibold text-white"
                                >
                                    {{ userName }}
                                </span>
                                <span
                                    class="mt-0.5 block truncate text-xs text-[#849ba9]"
                                >
                                    {{ companyName }}
                                </span>
                            </span>
                            <ChevronDown
                                class="size-3.5 shrink-0 text-[#849ba9]"
                                :class="sidebarCollapsed ? 'lg:hidden' : ''"
                            />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        class="min-w-60"
                        :side="sidebarCollapsed ? 'right' : 'top'"
                        align="end"
                        :side-offset="8"
                    >
                        <UserMenuContent :user="user" />
                    </DropdownMenuContent>
                </DropdownMenu>
                <p
                    class="mt-5 text-[11px] font-medium text-[#5f7887]"
                    :class="sidebarCollapsed ? 'lg:hidden' : ''"
                >
                    NexusERP
                </p>
            </div>
        </aside>

        <div
            class="min-h-screen transition-[padding] duration-300 ease-out motion-reduce:transition-none"
            :class="sidebarCollapsed ? 'lg:pl-[72px]' : 'lg:pl-[232px]'"
        >
            <header
                class="sticky top-0 z-30 flex h-16 items-center border-b border-slate-200 bg-white px-4 md:px-7"
            >
                <button
                    type="button"
                    class="mr-3 rounded-lg border border-slate-200 p-2 text-slate-600 transition hover:bg-slate-50 lg:hidden"
                    aria-label="Abrir menú"
                    @click="mobileOpen = true"
                >
                    <Menu class="size-4" />
                </button>

                <div class="flex min-w-0 items-center gap-2.5">
                    <Building2 class="hidden size-4 text-[#23c6c8] sm:block" />
                    <div class="min-w-0" data-test="active-company">
                        <p
                            class="truncate text-sm font-semibold text-slate-900"
                        >
                            {{ companyName }}
                        </p>
                        <p class="truncate text-xs text-slate-500">
                            <span
                                v-if="companyRfc"
                                class="rounded bg-[#23c6c8]/10 px-1.5 py-0.5 font-semibold text-[#0e7f82]"
                                >RFC: {{ companyRfc }}</span
                            >
                            <template v-else>Sin RFC registrado</template>
                        </p>
                    </div>
                </div>

                <div class="ml-auto flex items-center gap-3">
                    <form
                        role="search"
                        aria-label="Vistas de NexusERP"
                        class="relative"
                        @submit.prevent="openFirstSearchResult"
                        @focusin="searchFocused = true"
                        @focusout="onSearchFocusOut"
                        @keydown.esc.prevent.stop="dismissSearch"
                    >
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-3.5 -translate-y-1/2 text-slate-400"
                            aria-hidden="true"
                        />
                        <input
                            ref="searchInput"
                            v-model="searchQuery"
                            type="search"
                            aria-label="Buscar módulos y vistas"
                            autocomplete="off"
                            placeholder="Buscar vistas…"
                            class="h-9 w-32 rounded-lg border border-slate-200 bg-slate-50 pr-2 pl-8 text-[13px] text-slate-700 transition outline-none focus:border-[#23c6c8]/70 focus:bg-white focus:ring-2 focus:ring-[#23c6c8]/10 md:w-[270px]"
                            @input="searchFocused = true"
                        />
                        <div
                            v-if="showSearchResults"
                            class="absolute top-full right-0 z-10 mt-2 max-h-[60dvh] w-56 overflow-y-auto rounded-lg border border-slate-200 bg-white p-1 shadow-lg md:w-full"
                        >
                            <ul
                                v-if="searchResults.length"
                                aria-label="Resultados"
                            >
                                <li
                                    v-for="item in searchResults"
                                    :key="item.href"
                                >
                                    <Link
                                        :href="item.href"
                                        class="flex items-center gap-3 rounded-md px-3 py-2 text-sm text-slate-800 hover:bg-slate-50 focus-visible:bg-slate-100 focus-visible:outline-offset-[-2px]"
                                        @click="closeSearch"
                                    >
                                        <component
                                            :is="item.icon"
                                            class="size-4 shrink-0 text-slate-500"
                                            aria-hidden="true"
                                        />
                                        <span>
                                            <span class="block font-medium">
                                                {{ item.label }}
                                            </span>
                                            <span
                                                class="block text-xs text-slate-500"
                                            >
                                                {{ item.module }}
                                            </span>
                                        </span>
                                    </Link>
                                </li>
                            </ul>
                            <p
                                v-else
                                role="status"
                                class="px-3 py-2 text-sm text-slate-600"
                            >
                                No se encontraron vistas.
                            </p>
                        </div>
                    </form>

                    <button
                        type="button"
                        class="relative flex size-8 items-center justify-center rounded-full text-slate-500 transition hover:bg-slate-100 hover:text-slate-800"
                        aria-label="Notificaciones"
                    >
                        <Bell class="size-4" />
                        <span
                            class="absolute top-1.5 right-1.5 size-1.5 rounded-full bg-[#23c6c8]"
                        />
                    </button>

                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <button
                                type="button"
                                class="hidden items-center gap-2 rounded-lg px-1.5 py-1 text-left transition-colors hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-[#23c6c8]/40 focus-visible:outline-none sm:flex"
                                aria-label="Abrir menú de usuario"
                            >
                                <span class="text-right">
                                    <span
                                        class="block max-w-28 truncate text-[13px] font-semibold text-slate-900"
                                    >
                                        {{ userName }}
                                    </span>
                                    <span
                                        class="block text-[11px] text-slate-500"
                                        >Usuario</span
                                    >
                                </span>
                                <span
                                    class="flex size-[34px] items-center justify-center rounded-full bg-[#0a161e] text-xs font-semibold text-white"
                                >
                                    {{ initials }}
                                </span>
                                <ChevronDown class="size-3.5 text-slate-400" />
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            class="min-w-60"
                            align="end"
                            :side-offset="8"
                        >
                            <UserMenuContent :user="user" />
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </header>

            <main
                :class="
                    isAssistantPage
                        ? 'h-[calc(100dvh-4rem)] w-full overflow-hidden'
                        : 'mx-auto w-full max-w-[1500px] px-4 py-6 md:px-8 md:py-7'
                "
            >
                <NexusViewTransition
                    :direction="routeTransitionDirection"
                    mode="out-in"
                >
                    <div
                        :key="currentPath"
                        :class="isAssistantPage ? 'h-full' : ''"
                    >
                        <slot />
                    </div>
                </NexusViewTransition>
            </main>
        </div>

        <NexusAssistantWidget v-if="showAssistantWidget" />
    </div>
</template>
