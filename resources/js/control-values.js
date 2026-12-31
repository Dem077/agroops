export function localDate(year, month, day = 1) {
    const date = new Date(0);
    date.setFullYear(year, month - 1, day);
    date.setHours(12, 0, 0, 0);
    return date;
}
const pad = number => String(number).padStart(2, '0');
export const dateValue = date => `${String(date.getFullYear()).padStart(4, '0')}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
export function calendarDays(year, month) {
    const first = localDate(year, month);
    return Array.from({ length: 42 }, (_, index) => {
        const date = localDate(year, month, index - first.getDay() + 1);
        return { value: dateValue(date), day: date.getDate(), current: date.getMonth() + 1 === month };
    });
}
export function shiftMonth(year, month, offset) {
    const date = localDate(year, month + offset);
    if (date.getFullYear() < 1) return { year: 1, month: 1 };
    if (date.getFullYear() > 9999) return { year: 9999, month: 12 };
    return { year: date.getFullYear(), month: date.getMonth() + 1 };
}
export function pickerValue(date, kind, hour = 9, minute = 0) {
    if (kind === 'time') return `${pad(hour)}:${pad(minute)}`;
    const value = dateValue(date);
    if (kind === 'month') return value.slice(0, 7);
    return kind === 'datetime-local' ? `${value}T${pad(hour)}:${pad(minute)}` : value;
}
export function withinRange(value, min, max) {
    return (!min || value >= min) && (!max || value <= max);
}
export function controlLabel(value, kind) {
    if (!value) return kind === 'month' ? 'Choose month' : kind === 'time' ? 'Choose time' : 'Choose date';
    if (kind === 'time') return value;
    const [year, month, day = 1] = value.slice(0, 10).split('-').map(Number);
    const date = localDate(year, month, day);
    const options = kind === 'month' ? { month: 'long', year: 'numeric' } : { day: '2-digit', month: 'short', year: 'numeric' };
    return new Intl.DateTimeFormat('en-GB', options).format(date) + (kind === 'datetime-local' ? ` · ${value.slice(11, 16)}` : '');
}
export function matchingOptions(options, query = '') {
    const term = query.trim().toLocaleLowerCase();
    return Array.from(options).filter(option => !option.hidden && (!term || option.textContent.toLocaleLowerCase().includes(term)));
}
