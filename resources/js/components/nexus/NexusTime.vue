<script setup lang="ts">
import { CloudSun, Moon, MoonStar, Sun, Sunrise } from '@lucide/vue';
import { computed } from 'vue';
import { dayPeriod, formatClock } from '@/lib/timeOfDay';
import type { DayPeriod } from '@/lib/timeOfDay';

/** Hora en 12 h con su momento del día: «1:20:19 a.m.» y debajo «Madrugada». */
const props = withDefaults(
    defineProps<{ time?: string | null; nextDay?: boolean }>(),
    { time: null, nextDay: false },
);

const styles: Record<DayPeriod, { icon: typeof Sun; tone: string }> = {
    Madrugada: { icon: MoonStar, tone: 'bg-violet-50 text-violet-700' },
    Mañana: { icon: Sunrise, tone: 'bg-amber-50 text-amber-800' },
    Mediodía: { icon: Sun, tone: 'bg-orange-50 text-orange-800' },
    Tarde: { icon: CloudSun, tone: 'bg-sky-50 text-sky-800' },
    Noche: { icon: Moon, tone: 'bg-slate-200 text-slate-700' },
};
const period = computed(() => (props.time ? dayPeriod(props.time) : null));
</script>

<template>
    <span v-if="time && period" class="inline-flex flex-col items-start gap-1">
        <span class="whitespace-nowrap tabular-nums">{{
            formatClock(time)
        }}</span>
        <span
            class="inline-flex items-center gap-1 rounded-full px-1.5 py-0.5 font-sans text-[10px] leading-none font-medium whitespace-nowrap"
            :class="styles[period].tone"
        >
            <component
                :is="styles[period].icon"
                class="size-3"
                aria-hidden="true"
            />
            {{ period }}
        </span>
        <span
            v-if="nextDay"
            class="font-sans text-[10px] leading-none font-medium text-rose-600"
            >Día siguiente</span
        >
    </span>
    <span v-else>—</span>
</template>
