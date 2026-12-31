import type { Shared } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

export function useApp() {
    const page = usePage<Shared>();
    const auth = computed(() => page.props.auth);
    const can = (permission: string) => auth.value?.permissions.includes(permission) ?? false;
    return { page, auth, can };
}

const dark = ref(typeof document !== 'undefined' && document.documentElement.classList.contains('dark'));
export function useTheme() {
    const toggle = () => {
        dark.value = !dark.value;
        document.documentElement.classList.toggle('dark', dark.value);
        try {
            localStorage.theme = dark.value ? 'dark' : 'light';
        } catch {
            /* private mode: the choice lasts for this visit */
        }
    };
    return { dark, toggle };
}
