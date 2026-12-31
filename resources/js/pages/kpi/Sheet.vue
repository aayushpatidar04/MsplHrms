<script setup lang="ts">
import Chart from '@/components/Chart.vue';
import KpiSheetTable from '@/components/KpiSheetTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { useLive } from '@/composables/useRealtime';
import { month, num } from '@/lib/format';
import type { KpiSheet } from '@/types';
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
const props = defineProps<{ sheet: KpiSheet; payout: any; can: any; history?: any[] }>();
useLive(['kpi'], ['sheet', 'payout']);
const editing = ref(false);
const form = useForm({ lines: Object.fromEntries(props.sheet.lines.map((l) => [l.id, { target: l.target, weightage: l.weightage }])) as Record<number, { target: string | null; weightage: string }> });
const set = (status: string) => router.post(`/kpi/sheets/${props.sheet.id}/status`, { status }, { preserveScroll: true });
</script>

<template>
    <PageHeader :title="`${sheet.employee.name}, ${month(sheet.month)}`" :crumbs="[{ label: 'KPI team results', href: `/kpi/team?month=${sheet.month}` }]"><template #sub><p v-if="payout" class="text-sm text-muted-foreground">Pays {{ num(payout.percent) }}% of variable bonus</p></template>
        <Button v-if="can.edit" variant="outline" @click="editing = !editing">Edit targets</Button><Button v-if="can.submit" @click="set('submitted')">Submit month</Button><Button v-if="can.approve && ['active', 'submitted'].includes(sheet.status)" @click="set('approved')">Approve month</Button><Button v-if="can.approve && sheet.status === 'approved'" variant="outline" @click="set('active')">Reopen</Button><Button v-if="can.lock && ['approved', 'locked'].includes(sheet.status)" variant="outline" @click="set(sheet.status === 'locked' ? 'approved' : 'locked')">{{ sheet.status === 'locked' ? 'Unlock' : 'Lock' }}</Button><Button variant="outline" as="a" :href="`/kpi/sheets/${sheet.id}/export`">Excel</Button></PageHeader>
    <form v-if="editing" class="panel mb-4 p-4" @submit.prevent="form.put(`/kpi/sheets/${sheet.id}/lines`, { preserveScroll: true, onSuccess: () => (editing = false) })"><table class="tbl"><thead><tr><th>Parameter</th><th class="w-44">Target</th><th class="w-32">Weightage %</th></tr></thead><tbody><tr v-for="l in sheet.lines" :key="l.id"><td>{{ l.parameter }}</td><td><input v-model="form.lines[l.id].target" class="field" :aria-label="`Target for ${l.parameter}`" /></td><td><input v-model="form.lines[l.id].weightage" class="field" :aria-label="`Weightage for ${l.parameter}`" /></td></tr></tbody></table><p v-for="(e, k) in form.errors" :key="k" class="mt-2 text-sm text-destructive">{{ e }}</p><Button type="submit" class="mt-3">Save targets</Button></form>
    <KpiSheetTable :sheet="sheet" class="mb-4" />
    <p v-if="sheet.source === 'legacy' && sheet.status === 'locked'" class="mb-4 text-sm text-muted-foreground">The rating is the one given in the KPI software. The score is recalculated from the approved entries, so for older months the two can differ.</p>
    <section v-if="history?.length" class="panel p-4"><Chart title="Rating by month" :labels="history.map((h) => month(h.month))" :series="[{ name: 'Rating out of 5', values: history.map((h) => h.rating) }]" :max="5" :height="200" /></section>
</template>
