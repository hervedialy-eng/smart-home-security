const TIMEZONE = 'Africa/Abidjan';

export function formatDateTime(iso: string | null, empty = '—'): string {
    if (!iso) {
        return empty;
    }

    return new Intl.DateTimeFormat('fr-FR', {
        dateStyle: 'short',
        timeStyle: 'medium',
        timeZone: TIMEZONE,
    }).format(new Date(iso));
}

export function formatDuration(
    startIso: string,
    endIso: string | null,
): string {
    if (!endIso) {
        return 'en cours';
    }

    const seconds = Math.max(
        0,
        Math.round((Date.parse(endIso) - Date.parse(startIso)) / 1000),
    );

    if (seconds < 60) {
        return `${seconds} s`;
    }

    return `${Math.floor(seconds / 60)} min ${seconds % 60} s`;
}
