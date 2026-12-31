<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { money, month as label, num } from '@/lib/format';
import { computed } from 'vue';
const props = defineProps<{ slip: any; month: string; lines: any[] }>();
const by = (t: string) => props.lines.filter((l) => l.type === t);
const groups = computed(() => [{ title: 'Earnings', rows: by('earning'), total: props.slip.gross_earnings }, { title: 'Deductions', rows: by('deduction'), total: props.slip.total_deductions }, { title: 'Employer contributions', rows: by('employer'), total: props.slip.employer_cost }]);
const how = (b: any) => { if (!b) return ''; if (b.payable_days !== undefined) return `${money(b.monthly)} x ${num(b.payable_days)} of ${b.of_days} days`; if (b.payout_percent) return `${num(b.payout_percent)}% of ${money(b.base)} for a KPI score of ${num(b.kpi_score)}`; if (b.pf_wages) return `on wages of ${money(b.pf_wages)}`; if (b.esic_wages) return `on wages of ${money(b.esic_wages)}`; if (b.hours) return `${num(b.hours)} h at ${money(b.hourly_rate)} x ${num(b.multiplier)}`; if (b.number) return `instalment ${b.number}`; return b.reason ?? ''; };
</script>

<template>
    <PageHeader :title="`Payslip, ${label(month)}`"><template #sub><p class="text-sm text-muted-foreground">{{ slip.snapshot.name }} ({{ slip.snapshot.employee_code }}), {{ slip.snapshot.designation }}, {{ slip.snapshot.branch }}</p></template><Button variant="outline" as="a" :href="`/payslips/${slip.id}/pdf`">Download PDF</Button></PageHeader>
    <p v-if="slip.status === 'draft'" class="panel mb-4 border-l-4 border-l-warn p-3 text-sm">Draft. Figures can change until payroll is approved.</p>
    <div class="panel mb-4 flex flex-wrap items-baseline gap-x-10 gap-y-2 p-4"><p><span class="block text-sm text-muted-foreground">Net pay</span><span class="text-3xl font-semibold">{{ money(slip.net_pay) }}</span></p><p class="text-sm text-muted-foreground">{{ num(slip.payable_days) }} payable days of {{ num(slip.days_in_month) }}<template v-if="Number(slip.lop_days)">, {{ num(slip.lop_days) }} loss of pay</template></p></div>
    <div class="grid items-start gap-4 lg:grid-cols-3"><section v-for="g in groups" :key="g.title" class="panel"><table class="tbl"><thead><tr><th>{{ g.title }}</th><th class="num">Amount</th></tr></thead><tbody><tr v-for="l in g.rows" :key="l.id"><td>{{ l.name }}<span v-if="how(l.basis)" class="block text-xs text-muted-foreground">{{ how(l.basis) }}</span></td><td class="num">{{ money(l.amount) }}</td></tr><tr><td class="font-semibold">Total</td><td class="num font-semibold">{{ money(g.total) }}</td></tr></tbody></table></section></div>
</template>
