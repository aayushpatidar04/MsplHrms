<script setup lang="ts">
import CellValue from '@/components/CellValue.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pager from '@/components/Pager.vue';
import RelationSelect from '@/components/RelationSelect.vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuCheckboxItem, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useApp } from '@/composables/useApp';
import { words } from '@/lib/format';
import type { Meta, Page, Row } from '@/types';
import { Link, router, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Columns3, Download, Filter, Plus, Upload } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';

const props = defineProps<{ meta: Meta; rows: Page<Row>; query: { q?: string; filter?: Record<string, any>; sort?: string }; savedFilters: { id: number; name: string; filters: any }[] }>();
const { can } = useApp();
const base = computed(() => `/r/${props.meta.key}`);
const q = ref(props.query.q ?? '');
const filter = reactive<Record<string, any>>({ ...(props.query.filter ?? {}) });
const showFilters = ref(Object.keys(filter).length > 0);
const off = ref<string[]>([]);
try { off.value = JSON.parse(localStorage.getItem(`cols.${props.meta.key}`) ?? '[]'); } catch { /* default columns */ }
watch(off, (v) => { try { localStorage.setItem(`cols.${props.meta.key}`, JSON.stringify(v)); } catch { /* this visit only */ } }, { deep: true });
const columns = computed(() => props.meta.columns.filter((c) => !off.value.includes(c.name)));
const active = computed(() => Object.values(filter).filter((v) => (v && typeof v === 'object' ? v.from || v.to : v !== '' && v !== null && v !== undefined)).length);
const params = (extra = {}) => ({ q: q.value || undefined, filter: Object.fromEntries(Object.entries(filter).filter(([, v]) => v !== '' && v !== null && v !== undefined)), sort: props.query.sort, ...extra });
const load = (extra = {}) => router.get(base.value, params(extra) as any, { preserveState: true, preserveScroll: true, only: ['rows', 'query'], replace: true });
let timer: ReturnType<typeof setTimeout>;
watch(q, () => { clearTimeout(timer); timer = setTimeout(load, 300); });
watch(filter, () => load());
const sort = (name: string) => load({ sort: props.query.sort === name ? `-${name}` : name });
const range = (name: string, end: 'from' | 'to', value: string) => (filter[name] = { ...(filter[name] ?? {}), [end]: value || undefined });
const exportUrl = computed(() => { const s = new URLSearchParams(); if (q.value) s.set('q', q.value); Object.entries(filter).forEach(([k, v]) => (v && typeof v === 'object' ? Object.entries(v).forEach(([e, x]) => x && s.set(`filter[${k}][${e}]`, String(x))) : v && s.set(`filter[${k}]`, String(v)))); return `${base.value}/export?${s}`; });
const importing = ref(false);
const upload = useForm<{ file: File | null }>({ file: null });
const picked = ref<number[]>([]);
const canDeactivate = computed(() => props.meta.columns.some((c) => c.name === 'is_active') && can(`${props.meta.module}.deactivate`));
const bulk = () => confirm(`Deactivate ${picked.value.length} record(s)? They stay in history but can no longer be chosen.`) && router.post(`${base.value}/bulk-deactivate`, { ids: picked.value }, { preserveScroll: true, onSuccess: () => (picked.value = []) });
function saveFilter() {
    const name = prompt('Name for this filter');
    if (name) router.post(`${base.value}/filters`, { name, filters: params() } as any, { preserveScroll: true });
}
const apply = (f: any) => router.get(base.value, f, { preserveState: false });
</script>

<template>
    <PageHeader :title="meta.label">
        <Button v-if="meta.can.import" variant="outline" @click="importing = true"><Upload />Import</Button>
        <Button v-if="meta.can.export" variant="outline" as="a" :href="exportUrl"><Download />Export</Button>
        <Button v-if="meta.can.create" as-child><Link :href="`${base}/create`"><Plus />Add</Link></Button>
    </PageHeader>
    <div class="panel">
        <div class="flex flex-wrap items-center gap-2 border-b p-3" data-chrome>
            <input v-model="q" type="search" class="field max-w-xs" placeholder="Search this list" aria-label="Search this list" />
            <Button v-if="meta.filters.length" variant="outline" :aria-expanded="showFilters" @click="showFilters = !showFilters"><Filter />Filter<template v-if="active"> ({{ active }})</template></Button>
            <select v-if="savedFilters.length" class="field w-44" aria-label="Saved filters" @change="apply(savedFilters[Number(($event.target as HTMLSelectElement).value)]?.filters)"><option value="">Saved filters</option><option v-for="(f, i) in savedFilters" :key="f.id" :value="i">{{ f.name }}</option></select>
            <Button v-if="active" variant="ghost" @click="saveFilter">Save filter</Button>
            <Button v-if="picked.length" variant="outline" @click="bulk">Deactivate {{ picked.length }}</Button>
            <DropdownMenu><DropdownMenuTrigger as-child><Button variant="ghost" class="ml-auto"><Columns3 />Columns</Button></DropdownMenuTrigger><DropdownMenuContent align="end"><DropdownMenuCheckboxItem v-for="c in meta.columns" :key="c.name" :model-value="!off.includes(c.name)" @select.prevent @update:model-value="(v: any) => (off = v ? off.filter((x) => x !== c.name) : [...off, c.name])">{{ c.label }}</DropdownMenuCheckboxItem></DropdownMenuContent></DropdownMenu>
        </div>
        <div v-if="showFilters" class="grid gap-3 border-b bg-sunken p-3 sm:grid-cols-2 lg:grid-cols-4" data-chrome>
            <div v-for="f in meta.filters" :key="f.name"><span class="mb-1 block text-xs font-medium">{{ f.label }}</span>
                <RelationSelect v-if="f.type === 'relation'" v-model="filter[f.name]" :table="f.table!" placeholder="Any" />
                <select v-else-if="f.type === 'enum' || f.type === 'boolean'" v-model="filter[f.name]" class="field" :aria-label="f.label"><option :value="undefined">Any</option><option v-for="o in f.options ?? ['1', '0']" :key="o" :value="o">{{ f.type === 'boolean' ? (o === '1' ? 'Yes' : 'No') : words(o) }}</option></select>
                <div v-else-if="f.type === 'date'" class="flex gap-1"><input type="date" class="field" :aria-label="`${f.label} from`" :value="filter[f.name]?.from" @change="range(f.name, 'from', ($event.target as HTMLInputElement).value)" /><input type="date" class="field" :aria-label="`${f.label} to`" :value="filter[f.name]?.to" @change="range(f.name, 'to', ($event.target as HTMLInputElement).value)" /></div>
                <input v-else v-model.lazy="filter[f.name]" class="field" :type="f.name === 'month' ? 'month' : 'text'" :aria-label="f.label" />
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="tbl">
                <thead><tr><th v-if="canDeactivate" class="w-8"><span class="sr-only">Select</span></th><th v-for="c in columns" :key="c.name" :class="['money', 'decimal', 'decimal4', 'integer'].includes(c.type) && 'num'" :aria-sort="query.sort === c.name ? 'ascending' : query.sort === `-${c.name}` ? 'descending' : undefined"><button class="inline-flex items-center gap-1 hover:text-foreground" @click="sort(c.name)">{{ c.label }}<ArrowUp v-if="query.sort === c.name" class="size-3" /><ArrowDown v-if="query.sort === `-${c.name}`" class="size-3" /></button></th></tr></thead>
                <tbody>
                    <tr v-for="r in rows.data" :key="r.id" class="cursor-pointer hover:bg-accent/60" @click="router.visit(`${base}/${r.id}`)">
                        <td v-if="canDeactivate" @click.stop><input v-model="picked" type="checkbox" :value="r.id" class="size-4 accent-primary" :aria-label="`Select row ${r.id}`" /></td>
                        <td v-for="(c, i) in columns" :key="c.name" :class="['money', 'decimal', 'decimal4', 'integer'].includes(c.type) && 'num'"><Link v-if="i === 0" :href="`${base}/${r.id}`" class="font-medium hover:underline" @click.stop><CellValue :column="c" :value="r[c.name]" :hidden="r._hidden?.includes(c.name)" plain /></Link><CellValue v-else :column="c" :value="r[c.name]" :hidden="r._hidden?.includes(c.name)" /></td>
                    </tr>
                </tbody>
            </table>
            <div v-if="!rows.data.length" class="p-8 text-sm text-muted-foreground">{{ q || active ? 'No records match. Clear the search or filters to see everything.' : 'Nothing here yet.' }} <Link v-if="meta.can.create && !q && !active" :href="`${base}/create`" class="link">Add the first one</Link></div>
        </div>
        <Pager :page="rows" :only="['rows']" />
    </div>
    <Modal v-model:open="importing" title="Import from Excel" description="All rows are checked first. If any row has a problem, nothing is imported.">
        <form class="space-y-4" @submit.prevent="upload.post(`${base}/import`, { onSuccess: () => (importing = false) })"><p class="text-sm"><a :href="`${base}/import-template`" class="link">Download the template</a>, fill it in, then upload it. Use names or codes for linked records.</p><input type="file" class="field py-1.5" accept=".xlsx,.csv" required aria-label="Excel or CSV file" @change="upload.file = ($event.target as HTMLInputElement).files?.[0] ?? null" /><p v-if="upload.errors.file" class="text-sm text-destructive" role="alert">{{ upload.errors.file }}</p><Button type="submit" :disabled="upload.processing || !upload.file">Import</Button></form>
    </Modal>
</template>
