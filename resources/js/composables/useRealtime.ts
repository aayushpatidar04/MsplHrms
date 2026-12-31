import type { Shared } from '@/types';
import { router } from '@inertiajs/vue3';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { createBatcher, createDeduper, type Change } from './realtime';

let echo: Echo<'reverb'> | null = null;
export const connection = ref<'connecting' | 'live' | 'polling'>('connecting');
type Listener = { topics: string[]; run: () => void };
const listeners = new Set<Listener>();
const fresh = createDeduper();
const batch = createBatcher((topics) => {
    router.reload({ only: ['counts'] });
    listeners.forEach((l) => l.topics.some((t) => topics.some((x) => x.startsWith(t))) && l.run());
});
const catchUp = () => {
    router.reload({ only: ['counts'] });
    listeners.forEach((l) => l.run());
};
let poll: ReturnType<typeof setInterval> | null = null;

/** Called once by the layout. Without a socket the screens fall back to polling every 45 seconds. */
export function startRealtime(auth: Shared['auth'], companyIds: number[] = []) {
    if (echo || !auth) return;
    const env = import.meta.env;
    if (!env.VITE_REVERB_APP_KEY) return startPolling();
    (window as any).Pusher = Pusher;
    echo = new Echo({ broadcaster: 'reverb', key: env.VITE_REVERB_APP_KEY, wsHost: env.VITE_REVERB_HOST || location.hostname, wsPort: Number(env.VITE_REVERB_PORT ?? 80), wssPort: Number(env.VITE_REVERB_PORT ?? 443), forceTLS: (env.VITE_REVERB_SCHEME ?? 'https') === 'https', enabledTransports: ['ws', 'wss'] });
    let dropped = false;
    const socket = (echo.connector as any).pusher.connection;
    socket.bind('state_change', ({ current }: { current: string }) => {
        if (current === 'connected') {
            connection.value = 'live';
            stopPolling();
            if (dropped) catchUp(); // events missed while offline
            dropped = false;
        } else if (['unavailable', 'failed', 'disconnected'].includes(current)) {
            dropped = true;
            startPolling();
        }
    });
    const channels = [`user.${auth.id}`];
    if (auth.employee_id && auth.permissions.includes('attendance.view')) channels.push(`team.${auth.employee_id}`);
    if (auth.permissions.includes('attendance.view') && auth.roles.some((r) => ['management', 'hr_admin', 'finance_admin', 'payroll_admin', 'system_admin', 'auditor'].includes(r))) channels.push(...companyIds.map((id) => `company.${id}`));
    channels.forEach((name) => echo!.private(name).listen('.record.changed', (e: Change) => fresh(e.event_id) && batch(e.topic)));
}

function startPolling() {
    connection.value = 'polling';
    poll ??= setInterval(() => document.visibilityState === 'visible' && catchUp(), 45000);
}
function stopPolling() {
    if (poll) clearInterval(poll);
    poll = null;
}

/** Refresh part of a page when one of these topics changes. */
export function useLive(topics: string[], only: string[]) {
    const listener: Listener = { topics, run: () => router.reload({ only }) };
    onMounted(() => listeners.add(listener));
    onBeforeUnmount(() => listeners.delete(listener));
}
