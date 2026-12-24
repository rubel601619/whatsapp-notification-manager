export function statusLabel(status: string): string {
    const words = status.replaceAll('_', ' ');

    return words.charAt(0).toUpperCase() + words.slice(1);
}

export function maskedPhone(lastFour: string | null): string {
    return lastFour ? `•••• ${lastFour}` : '—';
}

export function utcTimestamp(value: string | null): string {
    return value ? `${value.replace('T', ' ').slice(0, 16)} UTC` : '—';
}
