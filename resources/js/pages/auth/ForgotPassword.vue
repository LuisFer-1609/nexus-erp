<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Recuperar contraseña',
        description:
            'Escribe tu correo para recibir un enlace de restablecimiento.',
    },
});

defineProps<{
    status?: string;
}>();

const inputClasses =
    'h-12 rounded-[7px] border-[#e2e8f0] bg-white px-4 text-base text-[#111827] shadow-none placeholder:text-[#94a3b8] focus-visible:border-[#23c6c8] focus-visible:ring-2 focus-visible:ring-[#23c6c8]/15 dark:border-[#e2e8f0] dark:bg-white dark:text-[#111827] dark:placeholder:text-[#94a3b8]';

const labelClasses =
    'text-[13px] font-semibold text-[#111827] dark:text-[#111827]';
</script>

<template>
    <Head title="Recuperar contraseña" />

    <div
        v-if="status"
        class="mb-5 rounded-lg bg-[#ecfdf5] px-4 py-3 text-[13px] font-medium text-[#047857]"
    >
        {{ status }}
    </div>

    <div class="space-y-6">
        <Form
            v-bind="email.form()"
            v-slot="{ errors, processing }"
            class="space-y-6"
        >
            <div class="space-y-2">
                <Label for="email" :class="labelClasses"
                    >Correo electrónico</Label
                >
                <Input
                    id="email"
                    type="email"
                    name="email"
                    autocomplete="off"
                    v-focus
                    placeholder="tu@empresa.com"
                    :class="inputClasses"
                />
                <InputError :message="errors.email" />
            </div>

            <Button
                type="submit"
                class="h-11 w-full rounded-md bg-[#23c6c8] text-sm font-semibold text-white shadow-none hover:bg-[#1eb1b3] focus-visible:ring-[#23c6c8]/30"
                :disabled="processing"
                data-test="email-password-reset-link-button"
            >
                <Spinner v-if="processing" />
                Enviar enlace de restablecimiento
            </Button>
        </Form>

        <div class="text-center text-sm text-[#64748b]">
            <span>¿Ya la recordaste?</span>
            <TextLink
                :href="login()"
                class="ml-1 font-semibold text-[#139b9e] no-underline hover:text-[#0e7f82]"
                >Inicia sesión</TextLink
            >
        </div>
    </div>
</template>
