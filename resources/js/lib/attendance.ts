export type AttendanceStatus =
    | 'A tiempo'
    | 'Retardo'
    | 'Salida anticipada'
    | 'Fuera de horario'
    | 'Falta'
    | 'Descanso';

export const attendanceTones: Record<
    AttendanceStatus,
    'green' | 'amber' | 'red' | 'slate'
> = {
    'A tiempo': 'green',
    Retardo: 'amber',
    'Salida anticipada': 'amber',
    'Fuera de horario': 'red',
    Falta: 'red',
    Descanso: 'slate',
};

/** 45 → «45 min», 80 → «1 h 20 min», 120 → «2 h 0 min». */
export const formatMinutes = (minutes: number): string =>
    minutes < 60
        ? `${minutes} min`
        : `${Math.floor(minutes / 60)} h ${minutes % 60} min`;

/** 47 → «47 s», 95 → «1 min 35 s», 4830 → «1 h 20 min 30 s». */
export const formatSeconds = (seconds: number): string => {
    if (seconds < 60) return `${seconds} s`;
    const rest = seconds % 60;
    return `${formatMinutes(Math.floor(seconds / 60))}${rest > 0 ? ` ${rest} s` : ''}`;
};
