<script setup lang="ts">
import MonthPicker from '@/components/MonthPicker.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useLive } from '@/composables/useRealtime';
import { num } from '@/lib/format';
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
const props = defineProps<{ month: string; rows: any[]; can: any }>();
useLive(['kpi'], ['rows']);
const q = ref('');
const only = ref('');
const list = computed(() => props.rows.filter((r) => `${r.name} ${r.department}`.toLowerCase().includes(q.value.toLowerCase()) && (!only.value || (only.value === 'none' ? !r.sheets.length : only.value === 'pending' ? r.sheets.some((s: any) => s.pending) : r.sheets.length))));
const without = computed(() => props.rows.filter((r) => !r.sheets.length).length);
</script>

<template>
    <PageHeader title="KPI team results"><template #sub><p class="text-sm text-muted-foreground">{{ rows.length - without }} of {{ rows.length }} people have a KPI this month</p></template><MonthPicker :model-value="month" @update:model-value="(m) => router.get('/kpi/team', { month: m }, { preserveState: true })" /><Button v-if="can.export" variant="outline" as-child><Link :href="`/reports/kpi_monthly?month=${month}`">Monthly report</Link></Button><Button v-if="can.assign" as-child><Link :href="`/kpi/assign?month=${month}`">Assign KPI</Link></Button></PageHeader>
    <div class="panel"><div class="flex flex-wrap gap-2 border-b p-3"><input v-model="q" type="search" class="field max-w-xs" placeholder="Find a person or department" aria-label="Find a person or department" /><select v-model="only" class="field w-52" aria-label="Show"><option value="">Everyone</option><option value="some">With a KPI</option><option value="none">Without a KPI</option><option value="pending">Entries to review</option></select></div>
        <div class="overflow-x-auto"><table class="tbl"><thead><tr><th>Name</th><th>Department</th><th>KPI</th><th class="num">Score</th><th class="num">Rating</th><th>Status</th><th class="num">To review</th></tr></thead><tbody><template v-for="r in list" :key="r.id"><tr v-for="s in r.sheets" :key="s.id"><td class="font-medium"><Link :href="`/kpi/sheets/${s.id}`" class="hover:underline">{{ r.name }}</Link></td><td>{{ r.department }}</td><td>{{ s.template }}</td><td class="num">{{ num(s.total_score) }}</td><td class="num font-semibold">{{ num(s.rating) }}</td><td><StatusBadge :value="s.status" /></td><td class="num"><Link v-if="s.pending" :href="`/kpi/review?employee=${r.id}`" class="link">{{ s.pending }}</Link></td></tr><tr v-if="!r.sheets.length"><td class="font-medium">{{ r.name }}</td><td>{{ r.department }}</td><td colspan="5" class="text-muted-foreground">Not assigned <Link v-if="can.assign" :href="`/kpi/assign?month=${month}&employee=${r.id}`" class="link">Assign</Link></td></tr></template></tbody></table><p v-if="!list.length" class="p-8 text-sm text-muted-foreground">Nobody matches.</p></div></div>
</template>
