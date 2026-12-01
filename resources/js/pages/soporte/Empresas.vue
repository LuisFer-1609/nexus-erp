<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';

type Company = { id: number; name: string; rfc: string | null };

const props = defineProps<{
    companies: Company[];
    selected: number | null;
}>();

const form = useForm({ company_id: props.selected ?? '' });

function choose(company: Company) {
    form.company_id = company.id;
    form.post('/soporte/empresa');
}
</script>

<template>
    <Head title="Elegir empresa" />

    <div class="mb-8">
        <p class="text-sm font-medium text-cyan-700">NexusERP / Soporte</p>
        <h1 class="mt-1 text-3xl font-semibold tracking-tight">
            Elige una empresa
        </h1>
        <p class="mt-2 text-sm text-slate-600">
            Consultarás la información de la empresa que elijas. Tu acceso es de
            solo lectura.
        </p>
    </div>

    <p v-if="companies.length === 0" class="text-sm text-slate-500">
        No hay empresas activas.
    </p>

    <ul v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <li
            v-for="company in companies"
            :key="company.id"
            class="rounded-xl border bg-white p-5"
            :class="
                selected === company.id
                    ? 'border-cyan-600 ring-2 ring-cyan-600/20'
                    : 'border-slate-200'
            "
        >
            <p class="font-semibold text-slate-900">{{ company.name }}</p>
            <p class="mt-1 text-sm text-slate-500">
                RFC: {{ company.rfc ?? 'Sin RFC' }}
            </p>
            <button
                type="button"
                class="mt-4 rounded-lg bg-cyan-700 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                :disabled="form.processing"
                @click="choose(company)"
            >
                {{
                    selected === company.id
                        ? 'Seguir consultando'
                        : 'Consultar esta empresa'
                }}
            </button>
        </li>
    </ul>
</template>
