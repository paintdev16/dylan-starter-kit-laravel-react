export function formatCents(cents: number | null | undefined): string {
    const value = (cents ?? 0) / 100;
    const sign = value < 0 ? '-' : '';
    const formatted = Math.abs(value).toLocaleString('es-PE', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

    return `${sign}S/ ${formatted}`;
}

export function centsToInput(cents: number | null | undefined): string {
    return ((cents ?? 0) / 100).toFixed(2);
}

export function solesToCents(raw: string): number {
    const normalized = raw.replace(',', '.').trim();
    if (normalized === '') {
        return 0;
    }

    const parsed = Number(normalized);
    if (!Number.isFinite(parsed)) {
        return 0;
    }

    return Math.round(parsed * 100);
}

export function formatDateTime(iso: string | null | undefined): string {
    if (!iso) {
        return '—';
    }

    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return iso;
    }

    return date.toLocaleString('es-PE', {
        timeZone: 'America/Lima',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

export function formatDate(dateString: string | null | undefined): string {
    if (!dateString) {
        return '—';
    }

    const parts = dateString.split('-');
    if (parts.length !== 3) {
        return dateString;
    }

    return `${parts[2]}/${parts[1]}/${parts[0]}`;
}

export function generateUuid(): string {
    if (
        typeof crypto !== 'undefined' &&
        typeof crypto.randomUUID === 'function'
    ) {
        return crypto.randomUUID();
    }

    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
        const rand = Math.floor(Math.random() * 16);
        const value = char === 'x' ? rand : (rand & 0x3) | 0x8;
        return value.toString(16);
    });
}

export const SOURCE_LABELS: Record<string, string> = {
    manual_search: 'Búsqueda manual',
    global_search: 'Búsqueda global',
    biometric_match: 'Huella biométrica',
};

export const MOVEMENT_TYPE_LABELS: Record<string, string> = {
    opening: 'Apertura de caja',
    ticket_credit: 'Abono por tickets',
    cash_payment: 'Pago en efectivo',
    closing: 'Cierre de caja',
};

export const MEAL_LABELS: Record<string, string> = {
    breakfast: 'Desayuno',
    lunch: 'Almuerzo',
};

export const MENU_TYPE_LABELS: Record<string, string> = {
    economic: 'Económico',
    special: 'Especial',
};
