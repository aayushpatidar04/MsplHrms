import AppLayout from '@/layouts/AppLayout.vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { createPinia } from 'pinia';
import { createApp, h, type DefineComponent } from 'vue';

createInertiaApp({
    title: (title) => (title ? `${title} | MSPL HRMS` : 'MSPL HRMS'),
    resolve: async (name) => {
        const pages = import.meta.glob<{ default: DefineComponent & { layout?: unknown } }>('./pages/**/*.vue');
        const page = (await pages[`./pages/${name}.vue`]()).default;
        if (!name.startsWith('auth/') && name !== 'Error') page.layout ??= AppLayout;
        return page;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).use(createPinia()).mount(el!);
    },
    progress: { color: '#f5b335' },
});
