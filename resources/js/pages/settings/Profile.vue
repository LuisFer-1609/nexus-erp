<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import InputError from '@/components/InputError.vue';
import NexusPageHeader from '@/components/nexus/NexusPageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        title: 'Mi perfil',
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const authInfo = computed(
    () => page.props.auth as { role?: string; company?: string },
);

const initials = computed(() =>
    (user.value?.name ?? '')
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part: string) => part[0]?.toUpperCase())
        .join(''),
);

const inputClasses =
    'h-10 rounded-lg border-slate-200 bg-white px-3 text-sm text-slate-900 shadow-none placeholder:text-slate-400 focus-visible:border-[#23c6c8] focus-visible:ring-2 focus-visible:ring-[#23c6c8]/15 dark:border-slate-200 dark:bg-white dark:text-slate-900 dark:placeholder:text-slate-400';

const labelClasses = 'text-xs font-semibold text-slate-600 dark:text-slate-600';
</script>

<template>
    <Head title="Mi perfil" />

    <NexusPageHeader
        eyebrow="Cuenta / Perfil"
        title="Mi perfil"
        description="Actualiza tu nombre y correo. Tu rol y empresa los administra un administrador."
    />

    <div class="grid gap-6 lg:grid-cols-[320px_1fr]">
        <aside
            class="h-fit rounded-xl border border-slate-200 bg-white p-6 dark:bg-white"
        >
            <div class="flex items-center gap-4">
                <div
                    class="flex size-14 shrink-0 items-center justify-center rounded-full bg-[#23c6c8] text-lg font-semibold text-white"
                >
                    {{ initials || '?' }}
                </div>
                <div class="min-w-0">
                    <p class="truncate text-base font-semibold text-slate-900">
                        {{ user?.name }}
                    </p>
                    <p class="truncate text-sm text-slate-500">
                        {{ user?.email }}
                    </p>
                </div>
            </div>

            <dl class="mt-6 space-y-4 border-t border-slate-100 pt-6 text-sm">
                <div>
                    <dt class="text-xs font-semibold text-slate-500">Rol</dt>
                    <dd class="mt-1 text-slate-900">
                        {{ authInfo.role || 'Sin rol asignado' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold text-slate-500">
                        Empresa
                    </dt>
                    <dd class="mt-1 text-slate-900">
                        {{ authInfo.company || 'Sin empresa asignada' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold text-slate-500">Correo</dt>
                    <dd class="mt-1">
                        <span
                            v-if="user?.email_verified_at"
                            class="inline-flex rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700"
                            >Verificado</span
                        >
                        <span
                            v-else
                            class="inline-flex rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700"
                            >Sin verificar</span
                        >
                    </dd>
                </div>
            </dl>
        </aside>

        <div class="space-y-6">
            <section
                class="rounded-xl border border-slate-200 bg-white p-6 dark:bg-white"
            >
                <h2 class="text-lg font-semibold text-slate-900">
                    Datos personales
                </h2>
                <p class="mt-1 text-sm text-slate-500">
                    Esta información aparece en el menú y en los registros que
                    creas.
                </p>

                <Form
                    v-bind="ProfileController.update.form()"
                    class="mt-6 space-y-6"
                    v-slot="{ errors, processing }"
                >
                    <div class="grid gap-6 md:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="name" :class="labelClasses"
                                >Nombre</Label
                            >
                            <Input
                                id="name"
                                name="name"
                                :default-value="user?.name"
                                required
                                autocomplete="name"
                                placeholder="Nombre completo"
                                :class="inputClasses"
                            />
                            <InputError :message="errors.name" />
                        </div>

                        <div class="space-y-2">
                            <Label for="email" :class="labelClasses"
                                >Correo electrónico</Label
                            >
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                :default-value="user?.email"
                                required
                                autocomplete="username"
                                placeholder="tu@empresa.com"
                                :class="inputClasses"
                            />
                            <InputError :message="errors.email" />
                        </div>
                    </div>

                    <div
                        v-if="
                            page.props.mustVerifyEmail &&
                            !user?.email_verified_at
                        "
                        class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800"
                    >
                        Tu correo aún no está verificado.
                        <Link
                            :href="send()"
                            as="button"
                            class="ml-1 font-semibold text-[#139b9e] underline underline-offset-4 hover:text-[#0e7f82]"
                        >
                            Reenviar correo de verificación
                        </Link>
                        <p
                            v-if="
                                page.props.status === 'verification-link-sent'
                            "
                            class="mt-2 font-medium text-emerald-700"
                        >
                            Te enviamos un nuevo enlace de verificación.
                        </p>
                    </div>

                    <div class="flex justify-end">
                        <Button
                            type="submit"
                            :disabled="processing"
                            data-test="update-profile-button"
                            class="h-10 rounded-md bg-[#23c6c8] px-5 text-sm font-semibold text-white shadow-none hover:bg-[#1eb1b3]"
                        >
                            Guardar cambios
                        </Button>
                    </div>
                </Form>
            </section>

            <DeleteUser />
        </div>
    </div>
</template>
