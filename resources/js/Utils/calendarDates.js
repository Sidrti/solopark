const millisecondsPerDay = 86_400_000;

export function localCalendarDate(date = new Date()) {
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${date.getFullYear()}-${month}-${day}`;
}

export function addCalendarDays(date, days) {
    return new Date(Date.parse(date) + days * millisecondsPerDay).toISOString().slice(0, 10);
}

export function formatCalendarDate(date) {
    return new Date(date).toLocaleDateString('en-US', {
        timeZone: 'UTC',
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}
