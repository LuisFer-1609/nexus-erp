<script setup lang="ts">
import {
    Building2,
    Check,
    Copy,
    Download,
    KeyRound,
    Mail,
    ShieldCheck,
    X,
} from '@lucide/vue';
import { ref } from 'vue';
import {
    downloadCredentialsTxt,
    type GeneratedCredentials,
} from '@/lib/credentialsExport';

const props = defineProps<{
    credentials: GeneratedCredentials | null;
}>();

const emit = defineEmits<{
    close: [];
}>();

const copiedField = ref<string | null>(null);

const copyText = async (text: string, field: string): Promise<void> => {
    try {
        await navigator.clipboard.writeText(text);
        copiedField.value = field;
        setTimeout(() => {
            if (copiedField.value === field) {
                copiedField.value = null;
            }
        }, 1800);
    } catch {
        // Ignorar si el navegador restringe el portapapeles
    }
};

const handleDownload = (): void => {
    if (props.credentials) {
        downloadCredentialsTxt(props.credentials);
    }
};
</script>

<template>
    <Teleport to="body">
        <div
            v-if="credentials"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/45 px-4 py-6 backdrop-blur-[2px]"
            @click.self="emit('close')"
        >
            <section
                role="dialog"
                aria-modal="true"
                class="w-full max-w-lg overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xl"
            >
                <div
                    class="flex items-start justify-between gap-3 border-b border-slate-100 bg-emerald-50/60 px-6 py-4"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700"
                        >
                            <ShieldCheck class="size-5" />
                        </div>
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">
                                Credenciales de acceso generadas
                            </h2>
                            <p class="text-xs text-slate-600">
                                Se descargó el archivo
                                <span class="font-mono font-semibold">{{
                                    credentials.filename
                                }}</span>
                                con los datos de inicio de sesión.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="inline-flex size-8 items-center justify-center rounded-lg text-slate-400 hover:bg-white hover:text-slate-700"
                        aria-label="Cerrar"
                        @click="emit('close')"
                    >
                        <X class="size-4" />
                    </button>
                </div>

                <div class="space-y-4 px-6 py-5 text-xs">
                    <div
                        class="grid gap-3 rounded-lg border border-slate-200 bg-slate-50/80 p-3.5 sm:grid-cols-2"
                    >
                        <div>
                            <p class="text-[11px] font-medium text-slate-500">
                                Empresa
                            </p>
                            <p class="mt-0.5 font-semibold text-slate-900">
                                {{ credentials.company_name }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] font-medium text-slate-500">
                                Usuario / Empleado
                            </p>
                            <p class="mt-0.5 font-semibold text-slate-900">
                                {{ credentials.employee_name }}
                                <span
                                    v-if="credentials.employee_code"
                                    class="font-mono font-normal text-slate-500"
                                >
                                    ({{ credentials.employee_code }})
                                </span>
                            </p>
                        </div>
                        <div v-if="credentials.position">
                            <p class="text-[11px] font-medium text-slate-500">
                                Puesto
                            </p>
                            <p class="mt-0.5 font-medium text-slate-800">
                                {{ credentials.position }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] font-medium text-slate-500">
                                Rol de acceso
                            </p>
                            <p class="mt-0.5 font-medium text-slate-800">
                                {{ credentials.role || 'General' }}
                            </p>
                        </div>
                    </div>

                    <div class="space-y-2.5">
                        <div
                            class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 px-3.5 py-2.5"
                        >
                            <div class="flex min-w-0 items-center gap-2.5">
                                <Building2
                                    class="size-4 shrink-0 text-cyan-700"
                                />
                                <div class="min-w-0">
                                    <p
                                        class="text-[10px] font-semibold tracking-wider text-slate-500 uppercase"
                                    >
                                        RFC de la empresa
                                    </p>
                                    <p
                                        class="truncate font-mono text-sm font-semibold text-slate-900"
                                    >
                                        {{ credentials.company_rfc }}
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                class="inline-flex h-8 shrink-0 items-center gap-1 rounded-md border border-slate-200 px-2.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-50"
                                @click="
                                    copyText(credentials.company_rfc, 'rfc')
                                "
                            >
                                <Check
                                    v-if="copiedField === 'rfc'"
                                    class="size-3.5 text-emerald-600"
                                />
                                <Copy v-else class="size-3.5" />
                                {{
                                    copiedField === 'rfc' ? 'Copiado' : 'Copiar'
                                }}
                            </button>
                        </div>

                        <div
                            class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 px-3.5 py-2.5"
                        >
                            <div class="flex min-w-0 items-center gap-2.5">
                                <Mail class="size-4 shrink-0 text-cyan-700" />
                                <div class="min-w-0">
                                    <p
                                        class="text-[10px] font-semibold tracking-wider text-slate-500 uppercase"
                                    >
                                        Correo corporativo
                                    </p>
                                    <p
                                        class="truncate font-mono text-sm font-semibold text-slate-900"
                                    >
                                        {{ credentials.email }}
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                class="inline-flex h-8 shrink-0 items-center gap-1 rounded-md border border-slate-200 px-2.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-50"
                                @click="copyText(credentials.email, 'email')"
                            >
                                <Check
                                    v-if="copiedField === 'email'"
                                    class="size-3.5 text-emerald-600"
                                />
                                <Copy v-else class="size-3.5" />
                                {{
                                    copiedField === 'email'
                                        ? 'Copiado'
                                        : 'Copiar'
                                }}
                            </button>
                        </div>

                        <div
                            class="flex items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50/50 px-3.5 py-2.5"
                        >
                            <div class="flex min-w-0 items-center gap-2.5">
                                <KeyRound
                                    class="size-4 shrink-0 text-amber-700"
                                />
                                <div class="min-w-0">
                                    <p
                                        class="text-[10px] font-semibold tracking-wider text-amber-700 uppercase"
                                    >
                                        Contraseña segura (única visualización)
                                    </p>
                                    <p
                                        class="truncate font-mono text-sm font-bold text-slate-900"
                                    >
                                        {{ credentials.password }}
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                class="inline-flex h-8 shrink-0 items-center gap-1 rounded-md border border-amber-300 bg-white px-2.5 text-[11px] font-semibold text-amber-900 hover:bg-amber-50"
                                @click="
                                    copyText(credentials.password, 'password')
                                "
                            >
                                <Check
                                    v-if="copiedField === 'password'"
                                    class="size-3.5 text-emerald-600"
                                />
                                <Copy v-else class="size-3.5" />
                                {{
                                    copiedField === 'password'
                                        ? 'Copiada'
                                        : 'Copiar'
                                }}
                            </button>
                        </div>
                    </div>

                    <p
                        class="rounded-lg bg-slate-50 px-3 py-2 text-[11px] text-slate-600"
                    >
                        La cuenta quedó activa, verificada y vinculada al
                        empleado (si se seleccionó). Por seguridad, esta
                        contraseña no volverá a mostrarse después de cerrar esta
                        ventana.
                    </p>
                </div>

                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-6 py-4"
                >
                    <button
                        type="button"
                        class="inline-flex h-10 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        @click="copyText(credentials.txt_content, 'all')"
                    >
                        <Check
                            v-if="copiedField === 'all'"
                            class="size-3.5 text-emerald-600"
                        />
                        <Copy v-else class="size-3.5" />
                        {{
                            copiedField === 'all'
                                ? 'Todo copiado'
                                : 'Copiar todo'
                        }}
                    </button>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="inline-flex h-10 items-center gap-1.5 rounded-lg bg-[#23c6c8] px-4 text-xs font-semibold text-white transition hover:bg-[#1bb2b4]"
                            @click="handleDownload"
                        >
                            <Download class="size-3.5" />
                            Descargar .txt
                        </button>
                        <button
                            type="button"
                            class="h-10 rounded-lg bg-slate-900 px-4 text-xs font-semibold text-white hover:bg-slate-800"
                            @click="emit('close')"
                        >
                            Listo
                        </button>
                    </div>
                </div>
            </section>
        </div>
    </Teleport>
</template>
