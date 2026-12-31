<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { date, words } from '@/lib/format';
import { Link, useForm } from '@inertiajs/vue3';
const props = defineProps<{ schemes: any[]; month: string; can: any }>();
const form = useForm({ incentive_scheme_id: null as number | null, month: props.month });
const run = (id: number) => { form.incentive_scheme_id = id; form.post('/incentives/run'); };
</script>

<template>
    <PageHeader title="Calculate incentives"><input v-model="form.month" type="month" class="field w-40" aria-label="Month" /><Button variant="outline" as-child><Link href="/r/incentive_transactions">Sales and collections</Link></Button><Button variant="outline" as-child><Link href="/r/incentive_targets">Targets</Link></Button></PageHeader>
    <p v-for="(e, k) in form.errors" :key="k" class="mb-3 text-sm text-destructive" role="alert">{{ e }}</p>
    <div class="panel overflow-x-auto"><table class="tbl"><thead><tr><th>Scheme</th><th>Based on</th><th>Conditions</th><th>Effective</th><th></th></tr></thead><tbody><tr v-for="s in schemes" :key="s.id"><td><Link :href="`/r/incentive_schemes/${s.id}`" class="font-medium hover:underline">{{ s.name }}</Link></td><td>{{ words(s.basis) }}, {{ s.incentive_slabs_count }} slabs</td><td>{{ [Number(s.min_target_percent) ? `${Number(s.min_target_percent)}% of target` : '', Number(s.min_kpi_score) ? `KPI score ${Number(s.min_kpi_score)}` : '', s.collection_required ? `${Number(s.collection_percent)}% collected` : ''].filter(Boolean).join(', ') || 'None' }}</td><td>{{ date(s.effective_from) }}<template v-if="s.effective_to"> to {{ date(s.effective_to) }}</template></td><td class="num"><Button v-if="can.run" size="sm" :disabled="form.processing" @click="run(s.id)">Calculate</Button></td></tr></tbody></table><p v-if="!schemes.length" class="p-8 text-sm text-muted-foreground">No active scheme. A sample scheme is ready to edit and activate under <Link href="/r/incentive_schemes" class="link">Incentive schemes</Link>.</p></div>
</template>
