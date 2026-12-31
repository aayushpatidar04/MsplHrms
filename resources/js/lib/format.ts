const TZ = 'Asia/Kolkata';

/** 2027-01-31 -> 31/01/2027. Plain dates never pass through a time zone. */
export function date(value?: string | null): string {
    if (!value) return '';
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value.slice(0, 10));
    if (value.length > 10) return new Intl.DateTimeFormat('en-GB', { timeZone: TZ }).format(new Date(value));
    return m ? `${m[3]}/${m[2]}/${m[1]}` : value;
}

export function time(value?: string | null): string {
    if (!value) return '';
    if (/^\d{2}:\d{2}/.test(value)) return value.slice(0, 5);
    return new Intl.DateTimeFormat('en-GB', { timeZone: TZ, hour: '2-digit', minute: '2-digit' }).format(new Date(value));
}

export const datetime = (value?: string | null) => (value ? `${date(value)} ${time(value)}` : '');

/** Indian grouping, from the exact decimal string the server sent. */
export function money(value?: string | number | null, paise = true): string {
    if (value === null || value === undefined || value === '') return '';
    const [whole, fraction = ''] = String(value).replace('-', '').split('.');
    const last = whole.slice(-3);
    const rest = whole.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',');
    return `${String(value).startsWith('-') ? '-' : ''}₹${rest ? `${rest},` : ''}${last}${paise ? `.${fraction.padEnd(2, '0').slice(0, 2)}` : ''}`;
}

/** 12500000 -> ₹1.25 Cr, for headline figures only. */
export function short(value?: string | number | null): string {
    const n = Number(value ?? 0);
    if (Math.abs(n) >= 1e7) return `₹${(n / 1e7).toFixed(2)} Cr`;
    if (Math.abs(n) >= 1e5) return `₹${(n / 1e5).toFixed(2)} L`;
    return money(String(Math.round(n)), false);
}

export function month(value?: string | null): string {
    if (!value) return '';
    const [y, m] = value.split('-');
    return `${['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][Number(m) - 1]} ${y}`;
}

export function shiftMonth(value: string, by: number): string {
    const [y, m] = value.split('-').map(Number);
    const total = y * 12 + (m - 1) + by;
    return `${Math.floor(total / 12)}-${String((total % 12) + 1).padStart(2, '0')}`;
}

export const words = (value?: string | null) => (value ? value.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase()) : '');
export const hours = (minutes?: number | null) => (minutes ? `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, '0')}m` : '');
export const num = (value?: string | number | null) => (value === null || value === undefined || value === '' ? '' : String(Number(value)));
