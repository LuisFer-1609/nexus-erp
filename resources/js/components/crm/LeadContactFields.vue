<script setup lang="ts">
import { fieldClass } from './leads';
import type { LeadContact } from './leads';

defineProps<{
    form: LeadContact;
    errors: Partial<Record<keyof LeadContact, string>>;
    focusName?: boolean;
}>();
</script>

<template>
    <label class="block space-y-1.5 text-sm font-medium text-slate-700">
        <span>Nombre completo</span>
        <input
            v-model.trim="form.full_name"
            v-focus="focusName === true"
            :class="fieldClass"
            required
            maxlength="255"
            autocomplete="name"
        />
        <span
            v-if="errors.full_name"
            class="block text-xs text-red-700"
            role="alert"
            >{{ errors.full_name }}</span
        >
    </label>
    <div class="grid gap-3 sm:grid-cols-2">
        <label class="space-y-1.5 text-sm font-medium text-slate-700">
            <span>Correo electrónico</span>
            <input
                v-model.trim="form.email"
                :class="fieldClass"
                type="email"
                maxlength="255"
                autocomplete="email"
            />
            <span
                v-if="errors.email"
                class="block text-xs text-red-700"
                role="alert"
                >{{ errors.email }}</span
            >
        </label>
        <label class="space-y-1.5 text-sm font-medium text-slate-700">
            <span>Teléfono</span>
            <input
                v-model.trim="form.phone"
                :class="fieldClass"
                type="tel"
                maxlength="20"
                autocomplete="tel"
            />
            <span
                v-if="errors.phone"
                class="block text-xs text-red-700"
                role="alert"
                >{{ errors.phone }}</span
            >
        </label>
    </div>
</template>
