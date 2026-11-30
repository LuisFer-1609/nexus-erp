export type DayPeriod = 'Madrugada' | 'Mañana' | 'Mediodía' | 'Tarde' | 'Noche';

const hourOf = (time: string): number => Number(time.slice(0, 2));

/** Madrugada 12–5:59 a.m., mañana 6–11:59, mediodía 12–12:59 p.m., tarde 1–6:59, noche 7–11:59. */
export const dayPeriod = (time: string): DayPeriod => {
    const hour = hourOf(time);
    if (hour < 6) return 'Madrugada';
    if (hour < 12) return 'Mañana';
    if (hour < 13) return 'Mediodía';
    if (hour < 19) return 'Tarde';
    return 'Noche';
};

/** «13:05:20» → «1:05:20 p.m.»; «00:30» → «12:30 a.m.». */
export const formatClock = (time: string): string => {
    const hour = hourOf(time);
    return `${hour % 12 || 12}${time.slice(2)} ${hour < 12 ? 'a.m.' : 'p.m.'}`;
};

/** «13:05» → «1:05 p.m. (tarde)», para textos corridos. */
export const formatTimeOfDay = (time: string): string =>
    `${formatClock(time)} (${dayPeriod(time).toLowerCase()})`;

/** La salida es del día siguiente cuando su hora es menor que la de entrada. */
export const isNextDay = (from: string | null, to: string | null): boolean =>
    from !== null && to !== null && to < from;
