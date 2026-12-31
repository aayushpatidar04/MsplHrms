<script setup lang="ts">
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useApp, useTheme } from '@/composables/useApp';
import { connection, startRealtime } from '@/composables/useRealtime';
import { groups, visibleItems } from '@/lib/menu';
import { Link, router } from '@inertiajs/vue3';
import { Bell, Briefcase, Building2, CheckSquare, ChevronDown, Clock, FileBarChart, IndianRupee, LayoutDashboard, Menu, Moon, PanelLeft, Search, Settings, Sun, Target, Users, X } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';

const { page, auth, can } = useApp();
const { dark, toggle } = useTheme();
const icons: Record<string, any> = { clock: Clock, target: Target, rupee: IndianRupee, people: Users, work: Briefcase, building: Building2, settings: Settings };
const path = computed(() => page.url.split('?')[0]);
const menu = computed(() => groups.map((g) => ({ ...g, list: visibleItems(g, page.props.nav, can, !!auth.value?.employee_id) })).filter((g) => g.list.length));
const here = (href: string) => path.value === href || (href.startsWith('/r/') && path.value.startsWith(`${href}/`));
const open = ref<string | null>(null);
const drawer = ref(false);
const narrow = ref(false);
watch(path, () => {
    open.value = menu.value.find((g) => g.list.some((i) => here(i.href)))?.label ?? open.value;
    drawer.value = false;
}, { immediate: true });

const toast = ref<{ kind: 'success' | 'error'; text: string } | null>(null);
let timer: ReturnType<typeof setTimeout>;
watch(() => [page.props.flash, page.props.errors], () => {
    const { success, error } = page.props.flash ?? {};
    const problem = error ?? page.props.errors?.form;
    const text = problem ?? success;
    if (!text) return;
    toast.value = { kind: problem ? 'error' : 'success', text };
    clearTimeout(timer);
    timer = setTimeout(() => (toast.value = null), problem || text.length > 90 ? 15000 : 5000);
}, { immediate: true, deep: true });

const q = ref('');
const found = ref<{ type: string; label: string; link: string }[]>([]);
let wait: ReturnType<typeof setTimeout>;
watch(q, (v) => {
    clearTimeout(wait);
    if (v.trim().length < 2) return (found.value = []);
    wait = setTimeout(async () => {
        const r = await fetch(`/search?q=${encodeURIComponent(v)}`, { headers: { Accept: 'application/json' } });
        if (r.ok) found.value = await r.json();
    }, 220);
});
const goto = (link: string) => {
    q.value = '';
    router.visit(link);
};
const selected = computed(() => page.props.units?.selected ?? {});
const setUnit = (key: string, value: string) => router.post('/unit', { ...selected.value, [key]: value || null }, { preserveScroll: true });
onMounted(() => startRealtime(auth.value, page.props.units?.companies.map((c) => c.id)));
</script>

<template>
    <div class="min-h-dvh lg:flex">
        <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-card focus:p-2">Skip to content</a>
        <div v-if="drawer" class="fixed inset-0 z-30 bg-black/50 lg:hidden" @click="drawer = false" />
        <aside data-chrome class="fixed inset-y-0 left-0 z-40 flex w-64 shrink-0 flex-col bg-sidebar text-sidebar-foreground transition-transform lg:sticky lg:top-0 lg:h-dvh lg:translate-x-0" :class="[drawer ? 'translate-x-0' : '-translate-x-full', narrow && 'lg:w-14']">
            <div class="flex h-14 items-center gap-2.5 px-4">
                <svg viewBox="0 0 24 24" class="size-6 shrink-0" aria-hidden="true"><rect x="1" y="4" width="4" height="16" rx="1" fill="#f5b335" /><rect x="7" y="8" width="4" height="12" rx="1" fill="#f5b335" /><rect x="13" y="12" width="4" height="8" rx="1" fill="#f5b335" /><rect x="19" y="16" width="4" height="4" rx="1" fill="#4b7089" /></svg>
                <span v-if="!narrow" class="text-lg font-semibold tracking-tight text-white">MSPL HRMS</span>
                <button class="ml-auto rounded p-1 lg:hidden" aria-label="Close menu" @click="drawer = false"><X class="size-5" /></button>
            </div>
            <nav class="flex-1 overflow-y-auto px-2 pb-4 text-sm" aria-label="Main">
                <Link href="/" class="nav-row" :class="path === '/' && 'nav-on'" :title="narrow ? 'Dashboard' : undefined"><LayoutDashboard class="size-4 shrink-0" /><span v-if="!narrow">Dashboard</span></Link>
                <Link href="/approvals" class="nav-row" :class="path === '/approvals' && 'nav-on'" :title="narrow ? 'My approvals' : undefined"><CheckSquare class="size-4 shrink-0" /><template v-if="!narrow"><span>My approvals</span><span v-if="page.props.counts?.approvals" class="ml-auto rounded bg-sidebar-primary px-1.5 text-xs font-semibold text-sidebar-primary-foreground">{{ page.props.counts.approvals }}</span></template></Link>
                <div v-for="g in menu" :key="g.label">
                    <button class="nav-row w-full" :aria-expanded="open === g.label" :title="narrow ? g.label : undefined" @click="narrow ? ((narrow = false), (open = g.label)) : (open = open === g.label ? null : g.label)"><component :is="icons[g.icon]" class="size-4 shrink-0" /><template v-if="!narrow"><span>{{ g.label }}</span><ChevronDown class="ml-auto size-4 transition-transform" :class="open === g.label && 'rotate-180'" /></template></button>
                    <ul v-if="open === g.label && !narrow" class="mb-2 ml-4 border-l border-sidebar-border pl-2"><li v-for="i in g.list" :key="i.href"><Link :href="i.href" class="block rounded px-2.5 py-1.5 hover:bg-sidebar-accent hover:text-white" :class="here(i.href) && 'bg-sidebar-accent font-medium text-white'" :aria-current="here(i.href) ? 'page' : undefined">{{ i.label }}</Link></li></ul>
                </div>
                <Link v-if="can('analytics.view')" href="/reports" class="nav-row" :class="path.startsWith('/reports') && 'nav-on'" :title="narrow ? 'Reports' : undefined"><FileBarChart class="size-4 shrink-0" /><span v-if="!narrow">Reports</span></Link>
            </nav>
            <button class="hidden items-center gap-3 border-t border-sidebar-border px-4 py-3 text-sm hover:text-white lg:flex" :aria-label="narrow ? 'Widen menu' : 'Narrow menu'" @click="narrow = !narrow"><PanelLeft class="size-4" /><span v-if="!narrow">Narrow menu</span></button>
        </aside>

        <div class="min-w-0 flex-1">
            <header data-chrome class="sticky top-0 z-20 flex flex-wrap items-center gap-2 border-b bg-card px-3 py-2 sm:px-5">
                <button class="rounded p-1.5 hover:bg-accent lg:hidden" aria-label="Open menu" @click="drawer = true"><Menu class="size-5" /></button>
                <div class="relative min-w-36 max-w-sm flex-1">
                    <Search class="pointer-events-none absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
                    <input v-model="q" type="search" class="field pl-8" placeholder="Search people, tasks, screens" aria-label="Search" @keydown.enter="found[0] && goto(found[0].link)" @keydown.esc="q = ''" />
                    <ul v-if="found.length" class="absolute inset-x-0 top-10 z-30 max-h-80 overflow-auto rounded-md border bg-popover p-1 shadow-md"><li v-for="f in found" :key="f.link"><button class="flex w-full justify-between gap-3 rounded px-2 py-1.5 text-left text-sm hover:bg-accent" @click="goto(f.link)"><span class="truncate">{{ f.label }}</span><span class="shrink-0 text-muted-foreground">{{ f.type }}</span></button></li></ul>
                </div>
                <div v-if="page.props.units" class="hidden items-center gap-2 md:flex">
                    <select v-if="page.props.units.companies.length > 1" class="field w-32" aria-label="Company" :value="selected.company_id ?? ''" @change="setUnit('company_id', ($event.target as HTMLSelectElement).value)"><option value="">All companies</option><option v-for="u in page.props.units.companies" :key="u.id" :value="u.id">{{ u.name }}</option></select>
                    <select class="field w-36" aria-label="Branch" :value="selected.branch_id ?? ''" @change="setUnit('branch_id', ($event.target as HTMLSelectElement).value)"><option value="">All branches</option><option v-for="u in page.props.units.branches" :key="u.id" :value="u.id">{{ u.name }}</option></select>
                    <select class="field w-40" aria-label="Department" :value="selected.department_id ?? ''" @change="setUnit('department_id', ($event.target as HTMLSelectElement).value)"><option value="">All departments</option><option v-for="u in page.props.units.departments" :key="u.id" :value="u.id">{{ u.name }}</option></select>
                </div>
                <div class="ml-auto flex items-center gap-1">
                    <span v-if="connection === 'polling'" class="hidden text-xs text-muted-foreground xl:inline" title="The live connection is unavailable; screens refresh every 45 seconds.">Refreshing every 45 s</span>
                    <button class="rounded p-2 hover:bg-accent" :aria-label="dark ? 'Use light theme' : 'Use dark theme'" @click="toggle"><component :is="dark ? Sun : Moon" class="size-4.5" /></button>
                    <Link href="/notifications" class="relative rounded p-2 hover:bg-accent" :aria-label="`Notifications, ${page.props.counts?.notifications ?? 0} unread`"><Bell class="size-4.5" /><span v-if="page.props.counts?.notifications" class="absolute right-0.5 top-0.5 min-w-4 rounded-full bg-destructive px-1 text-center text-[10px] font-semibold leading-4 text-destructive-foreground">{{ Math.min(99, page.props.counts.notifications) }}</span></Link>
                    <DropdownMenu>
                        <DropdownMenuTrigger class="flex items-center gap-1.5 rounded px-2 py-1.5 text-sm hover:bg-accent"><span class="hidden max-w-32 truncate sm:inline">{{ auth?.name }}</span><Users class="size-4.5 sm:hidden" /><ChevronDown class="size-3.5" /></DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-52">
                            <DropdownMenuItem v-if="auth?.employee_id" as-child><Link :href="`/r/employees/${auth.employee_id}`">My record</Link></DropdownMenuItem>
                            <DropdownMenuItem as-child><Link href="/profile">Security & preferences</Link></DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem as-child><Link href="/logout" method="post" as="button" class="w-full">Sign out</Link></DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </header>
            <main id="main" class="mx-auto max-w-[1500px] p-3 sm:p-5"><slot /></main>
        </div>
        <div v-if="toast" class="fixed bottom-4 right-4 z-50 flex max-w-md items-start gap-3 rounded-md border bg-popover p-3 text-sm shadow-lg" :class="toast.kind === 'error' ? 'border-l-4 border-l-destructive' : 'border-l-4 border-l-good'" :role="toast.kind === 'error' ? 'alert' : 'status'"><span class="break-words">{{ toast.text }}</span><button aria-label="Dismiss" @click="toast = null"><X class="size-4" /></button></div>
    </div>
</template>

<style scoped>
@reference '../../css/app.css';
.nav-row { @apply flex items-center gap-3 rounded px-2.5 py-2 hover:bg-sidebar-accent hover:text-white; }
.nav-on { @apply bg-sidebar-accent font-medium text-white; }
</style>
