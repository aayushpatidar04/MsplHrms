<script setup lang="ts">
import KpiSheetTable from '@/components/KpiSheetTable.vue';
import Chart from '@/components/Chart.vue';
import MonthPicker from '@/components/MonthPicker.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { useLive } from '@/composables/useRealtime';
import { month as label } from '@/lib/format';
import type { KpiSheet } from '@/types';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps<{ month: string; sheets: KpiSheet[]; today: string; history?: any[] }>();
useLive(['kpi'], ['sheets']);
const date = ref(props.today.startsWith(props.month) ? props.today : `${props.month}-01`);
watch(() => props.month, (m) => (date.value = props.today.startsWith(m) ? props.today : `${m}-01`));
const open = computed(() => props.sheets.filter((s) => ['active', 'submitted'].includes(s.status)));
const lines = computed(() => open.value.flatMap((s) => s.lines));
const day = computed(() => Number(date.value.slice(8)));
const form = useForm<{ date: string; entries: Record<number, { value: string; link: string; files: File[] }> }>({ date: '', entries: {} });
function fill() { form.entries = Object.fromEntries(lines.value.map((l) => [l.id, { value: l.entries[day.value]?.value ?? '', link: '', files: [] }])); form.clearErrors(); }
watch([lines, day], fill, { immediate: true });
const save = () => form.transform((d) => ({ ...d, date: date.value })).post('/kpi/entries', { preserveScroll: true, forceFormData: true });
const last = computed(() => { const [y, m] = props.month.split('-').map(Number); const end = `${props.month}-${new Date(Date.UTC(y, m, 0)).getUTCDate()}`; return end < props.today ? end : props.today; });
const declined = computed(() => props.sheets.flatMap((s) => s.lines.flatMap((l) => Object.entries(l.entries).filter(([, e]) => e.status === 'declined' && !e.seen).map(([d, e]) => ({ ...e, day: d, parameter: l.parameter })))));
</script>

<template>
    <PageHeader title="My KPI"><MonthPicker :model-value="month" @update:model-value="(m) => router.get('/kpi', { month: m }, { preserveState: true })" /></PageHeader>
    <section v-if="declined.length" class="panel mb-4 border-l-4 border-l-destructive p-4"><h2 class="mb-2 text-sm font-semibold">Declined entries</h2><ul class="space-y-2 text-sm"><li v-for="d in declined" :key="d.id" class="flex flex-wrap items-baseline justify-between gap-2"><span><b>{{ d.parameter }}</b>, {{ d.day }} {{ label(month) }}: {{ d.value }}. {{ d.note ?? 'No reason was recorded.' }}</span><button class="link" @click="router.post(`/kpi/entries/${d.id}/seen`, {}, { preserveScroll: true })">Got it</button></li></ul><p class="mt-2 text-sm text-muted-foreground">Correct the value for that date below and save it again.</p></section>
    <form v-if="lines.length" class="panel mb-4 p-4" @submit.prevent="save">
        <div class="mb-3 flex flex-wrap items-end gap-3"><h2 class="mr-auto text-sm font-semibold">Enter achievement</h2><label class="text-sm">Date <input v-model="date" type="date" class="field ml-1 inline-block w-40" :min="`${month}-01`" :max="last" required /></label></div>
        <div class="divide-y"><div v-for="l in lines" :key="l.id" class="grid items-end gap-3 py-3 md:grid-cols-[1fr_9rem_1fr_1fr]"><div><p class="text-sm font-medium">{{ l.parameter }}</p><p class="text-sm text-muted-foreground">Target {{ l.target ?? 'not set' }}, weightage {{ Number(l.weightage) }}%</p></div><label class="text-xs text-muted-foreground">Achieved<input v-model="form.entries[l.id].value" class="field text-foreground" /></label><label class="text-xs text-muted-foreground">Proof files<input type="file" multiple class="field py-1.5" @change="form.entries[l.id].files = Array.from(($event.target as HTMLInputElement).files ?? [])" /></label><label class="text-xs text-muted-foreground">or a link<input v-model="form.entries[l.id].link" type="url" class="field text-foreground" placeholder="https://drive.google.com/" /></label></div></div>
        <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-destructive" role="alert">{{ e }}</p>
        <Button type="submit" class="mt-2" :disabled="form.processing">Save for approval</Button>
    </form>
    <KpiSheetTable v-for="s in sheets" :key="s.id" :sheet="s" class="mb-4"><Button v-if="s.status === 'active'" size="sm" variant="outline" @click="router.post(`/kpi/sheets/${s.id}/status`, { status: 'submitted' }, { preserveScroll: true })">Submit month for approval</Button><Button size="sm" variant="outline" as="a" :href="`/kpi/sheets/${s.id}/export`">Excel</Button></KpiSheetTable>
    <div v-if="!sheets.length" class="panel p-8 text-sm text-muted-foreground">No KPI is assigned to you for {{ label(month) }}. Your manager assigns it.</div>
    <section v-if="history?.length" class="panel p-4"><Chart title="My rating by month" :labels="history.map((h) => label(h.month))" :series="[{ name: 'Rating out of 5', values: history.map((h) => h.rating) }]" :max="5" :height="200" /></section>
</template>
