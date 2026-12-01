<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { Plus } from '@lucide/vue';
import LeadContactFields from './LeadContactFields.vue';
import LeadTrackingFields from './LeadTrackingFields.vue';
import { fieldClass, primaryClass, secondaryClass } from './leads';
import type {
    LeadContact,
    Option,
    Responsible,
    Source,
    Tracking,
} from './leads';

const props = defineProps<{
    stages: Option[];
    sources: Source[];
    responsibles: Responsible[];
}>();
const open = defineModel<boolean>('open', { default: false });
const form = useForm<LeadContact & Tracking & { lead_source_id: number | '' }>({
    full_name: '',
    email: '',
    phone: '',
    lead_source_id: '',
    lead_stage_id: '',
    priority: '',
    responsible_user_id: '',
});

watch(open, (visible) => {
    if (!visible) return;
    form.resetAndClearErrors();
    form.lead_stage_id = props.stages[0]?.id ?? '';
    form.lead_source_id =
        props.sources.find((source) => source.code === 'manual')?.id ?? '';
});

function createLead() {
    form.post('/crm/leads', {
        onSuccess: () => {
            open.value = false;
        },
    });
}
</script>

<template>
    <Sheet v-model:open="open">
        <SheetTrigger :class="primaryClass"
            ><Plus class="size-4" /> Nuevo lead</SheetTrigger
        >
        <SheetContent class="w-full gap-0 overflow-y-auto bg-white sm:max-w-lg">
            <header class="border-b border-slate-200 px-6 py-5">
                <SheetTitle class="text-xl font-semibold text-slate-900"
                    >Nuevo lead</SheetTitle
                >
                <SheetDescription class="mt-1 text-sm text-slate-500"
                    >Registra un contacto y el canal por el que
                    llegó.</SheetDescription
                >
            </header>
            <form class="space-y-5 p-6" @submit.prevent="createLead">
                <LeadContactFields :form="form" :errors="form.errors" />
                <label
                    class="block space-y-1.5 text-sm font-medium text-slate-700"
                >
                    <span>Origen</span>
                    <select
                        v-model="form.lead_source_id"
                        :class="fieldClass"
                        required
                    >
                        <option disabled value="">Selecciona un origen</option>
                        <option
                            v-for="source in sources"
                            :key="source.id"
                            :value="source.id"
                        >
                            {{ source.name }}
                        </option>
                    </select>
                    <span
                        v-if="form.errors.lead_source_id"
                        class="block text-xs text-red-700"
                        >{{ form.errors.lead_source_id }}</span
                    >
                </label>
                <LeadTrackingFields
                    :form="form"
                    :errors="form.errors"
                    :stages="stages"
                    :responsibles="responsibles"
                />
                <div
                    class="flex justify-end gap-2 border-t border-slate-200 pt-5"
                >
                    <button
                        type="button"
                        :class="secondaryClass"
                        @click="open = false"
                    >
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        :class="primaryClass"
                        :disabled="form.processing || !form.full_name.trim()"
                    >
                        Guardar lead
                    </button>
                </div>
            </form>
        </SheetContent>
    </Sheet>
</template>
