<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { useTemplateRef } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';

const passwordInput = useTemplateRef('passwordInput');

const inputClasses =
    'h-10 rounded-lg border-slate-200 bg-white px-3 text-sm text-slate-900 shadow-none placeholder:text-slate-400 focus-visible:border-[#23c6c8] focus-visible:ring-2 focus-visible:ring-[#23c6c8]/15 dark:border-slate-200 dark:bg-white dark:text-slate-900 dark:placeholder:text-slate-400';
</script>

<template>
    <section
        class="rounded-xl border border-red-100 bg-white p-6 dark:bg-white"
    >
        <h2 class="text-lg font-semibold text-slate-900">Eliminar cuenta</h2>
        <p class="mt-1 text-sm text-slate-500">
            Elimina tu cuenta y todos sus datos asociados.
        </p>

        <div
            class="mt-6 flex flex-col gap-4 rounded-lg bg-red-50 p-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <p class="font-semibold text-red-700">Advertencia</p>
                <p class="text-sm text-red-600">
                    Procede con cuidado: esta acción no se puede deshacer.
                </p>
            </div>

            <Dialog>
                <DialogTrigger as-child>
                    <Button
                        variant="destructive"
                        class="h-10 shrink-0 rounded-md px-5 text-sm font-semibold shadow-none"
                        data-test="delete-user-button"
                        >Eliminar cuenta</Button
                    >
                </DialogTrigger>
                <DialogContent class="bg-white text-slate-900 dark:bg-white">
                    <Form
                        v-bind="ProfileController.destroy.form()"
                        reset-on-success
                        @error="() => passwordInput?.focus()"
                        :options="{
                            preserveScroll: true,
                        }"
                        class="space-y-6"
                        v-slot="{ errors, processing, reset, clearErrors }"
                    >
                        <DialogHeader class="space-y-3">
                            <DialogTitle class="text-slate-900"
                                >¿Seguro que quieres eliminar tu
                                cuenta?</DialogTitle
                            >
                            <DialogDescription class="text-slate-500">
                                Al eliminar tu cuenta se borrarán también todos
                                sus datos de forma permanente. Escribe tu
                                contraseña para confirmar.
                            </DialogDescription>
                        </DialogHeader>

                        <div class="grid gap-2">
                            <Label for="password" class="sr-only"
                                >Contraseña</Label
                            >
                            <PasswordInput
                                id="password"
                                name="password"
                                ref="passwordInput"
                                placeholder="Contraseña"
                                :class="inputClasses"
                            />
                            <InputError :message="errors.password" />
                        </div>

                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button
                                    variant="secondary"
                                    class="h-10 rounded-md px-5 text-sm font-semibold shadow-none"
                                    @click="
                                        () => {
                                            clearErrors();
                                            reset();
                                        }
                                    "
                                >
                                    Cancelar
                                </Button>
                            </DialogClose>

                            <Button
                                type="submit"
                                variant="destructive"
                                :disabled="processing"
                                data-test="confirm-delete-user-button"
                                class="h-10 rounded-md px-5 text-sm font-semibold shadow-none"
                            >
                                Eliminar cuenta
                            </Button>
                        </DialogFooter>
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    </section>
</template>
