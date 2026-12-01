<script setup lang="ts">
import { fieldClass, priorities } from './leads';
import type { Option, Responsible, Tracking } from './leads';

defineProps<{
    form: Tracking;
    errors: Partial<Record<keyof Tracking, string>>;
    stages: Option[];
    responsibles: Responsible[];
}>();
</script>

<template>
    <div class="grid gap-3 sm:grid-cols-3">
        <label class="space-y-1.5 text-xs font-semibold text-slate-700">
            <span>Etapa</span>
            <select v-model="form.lead_stage_id" :class="fieldClass" required>
                <option disabled value="">Selecciona una etapa</option>
                <option
                    v-for="stage in stages"
                    :key="stage.id"
                    :value="stage.id"
                >
                    {{ stage.name }}
                </option>
            </select>
            <span v-if="errors.lead_stage_id" class="block text-red-700">{{
                errors.lead_stage_id
            }}</span>
        </label>
        <label class="space-y-1.5 text-xs font-semibold text-slate-700">
            <span>Prioridad</span>
            <select v-model="form.priority" :class="fieldClass">
                <option value="">Sin prioridad</option>
                <option
                    v-for="priority in priorities"
                    :key="priority.value"
                    :value="priority.value"
                >
                    {{ priority.label }}
                </option>
            </select>
            <span v-if="errors.priority" class="block text-red-700">{{
                errors.priority
            }}</span>
        </label>
        <label class="space-y-1.5 text-xs font-semibold text-slate-700">
            <span>Responsable</span>
            <select v-model="form.responsible_user_id" :class="fieldClass">
                <option value="">Sin asignar</option>
                <option
                    v-for="person in responsibles"
                    :key="person.id"
                    :value="person.id"
                >
                    {{ person.name }} {{ person.last_name }}
                </option>
            </select>
            <span
                v-if="errors.responsible_user_id"
                class="block text-red-700"
                >{{ errors.responsible_user_id }}</span
            >
        </label>
    </div>
</template>
