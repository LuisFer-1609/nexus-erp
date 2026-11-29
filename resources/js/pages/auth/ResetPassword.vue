<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Establecer contraseña',
        description: 'Escribe una contraseña segura para acceder a NexusERP.',
    },
});

const props = defineProps<{
    token: string;
    email: string;
    passwordRules: string;
}>();

const inputEmail = ref(props.email);

const inputClasses =
    'h-12 rounded-[7px] border-[#e2e8f0] bg-white px-4 text-base text-[#111827] shadow-none placeholder:text-[#94a3b8] focus-visible:border-[#23c6c8] focus-visible:ring-2 focus-visible:ring-[#23c6c8]/15 dark:border-[#e2e8f0] dark:bg-white dark:text-[#111827] dark:placeholder:text-[#94a3b8]';

const readonlyClasses =
    'h-12 rounded-[7px] border-[#e2e8f0] bg-[#f8fafc] px-4 text-base text-[#475569] shadow-none dark:border-[#e2e8f0] dark:bg-[#f8fafc] dark:text-[#475569]';

const labelClasses =
    'text-[13px] font-semibold text-[#111827] dark:text-[#111827]';
</script>

<template>
    <Head title="Establecer contraseña" />

    <Form
        v-bind="update.form()"
        :transform="(data) => ({ ...data, token, email })"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col"
    >
        <div class="space-y-6">
            <div class="space-y-2">
                <Label for="email" :class="labelClasses"
                    >Correo electrónico</Label
                >
                <Input
                    id="email"
                    type="email"
                    name="email"
                    autocomplete="email"
                    v-model="inputEmail"
                    readonly
                    :class="readonlyClasses"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="space-y-2">
                <Label for="password" :class="labelClasses"
                    >Nueva contraseña</Label
                >
                <PasswordInput
                    id="password"
                    name="password"
                    autocomplete="new-password"
                    autofocus
                    placeholder="Contraseña"
                    :passwordrules="passwordRules"
                    :class="inputClasses"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="space-y-2">
                <Label for="password_confirmation" :class="labelClasses"
                    >Confirmar contraseña</Label
                >
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    autocomplete="new-password"
                    placeholder="Confirmar contraseña"
                    :passwordrules="passwordRules"
                    :class="inputClasses"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <Button
                type="submit"
                class="h-11 w-full rounded-md bg-[#23c6c8] text-sm font-semibold text-white shadow-none hover:bg-[#1eb1b3] focus-visible:ring-[#23c6c8]/30"
                :disabled="processing"
                data-test="reset-password-button"
            >
                <Spinner v-if="processing" />
                Establecer contraseña
            </Button>
        </div>
    </Form>
</template>
