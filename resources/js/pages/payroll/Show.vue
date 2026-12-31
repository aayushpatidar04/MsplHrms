<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import Pager from '@/components/Pager.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { money, month, num } from '@/lib/format';
import { Link, router } from '@inertiajs/vue3';
import { Check, Download } from '@lucide/vue';
import { computed, ref } from 'vue';
const props = defineProps<{ period: any; blockers: string[]; totals: any; slips: any; workflow: any[] | null; can: any }>();
const busy = ref(false);
const run = (action: string) => router.post(`/payroll/${props.period.id}/${action}`, {}, { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
const stage = computed(() => ({ open: 0, returned: 0, rejected: 0, calculated: 1, verified: 2, pending_approval: 3, approved: 4, locked: 4, paid: 4 })[props.period.status as string] ?? 0);
const steps = computed(() => [['Calculate', props.period.calculated_name], ['Verify', props.period.verified_name], ['Send for approval', ''], ['Approve and lock', ''], ['Publish payslips', '']]);
</script>

<template>
    <PageHeader :title="`Payroll, ${month(period.month)}`" :crumbs="[{ label: 'Payroll runs', href: '/payroll' }]"><template #sub><p class="text-sm text-muted-foreground">{{ period.company.name }}</p></template>
        <Button v-if="can.calculate && stage <= 2" :variant="stage ? 'outline' : 'default'" :disabled="busy || !!blockers.length" @click="run('calculate')">{{ busy ? 'Working' : stage ? 'Recalculate' : 'Calculate' }}</Button><Button v-if="can.verify && period.status === 'calculated'" :disabled="busy" @click="run('verify')">Verify</Button><Button v-if="can.submit && period.status === 'verified'" :disabled="busy" @click="run('submit')">Send for approval</Button><Button v-if="can.publish && stage === 4" :disabled="busy" @click="run('publish')">Publish payslips</Button><Button v-if="can.bank && stage === 4" variant="outline" as="a" :href="`/payroll/${period.id}/bank-file`"><Download />Bank file</Button></PageHeader>
    <ol class="panel mb-4 grid gap-3 p-4 text-sm sm:grid-cols-5"><li v-for="([s, who], i) in steps" :key="s" class="flex items-start gap-2" :class="i > stage && 'text-muted-foreground'"><span class="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full border text-xs" :class="i < stage && 'border-good bg-good text-background'"><Check v-if="i < stage" class="size-3" /><template v-else>{{ i + 1 }}</template></span><span><span class="font-medium">{{ s }}</span><span v-if="who && i < stage" class="block text-muted-foreground">{{ who }}</span></span></li></ol>
    <div v-if="blockers.length" class="panel mb-4 border-l-4 border-l-destructive p-4 text-sm" role="alert"><p v-for="b in blockers" :key="b">{{ b }} <Link :href="`/attendance/register?month=${period.month}`" class="link">Open the register</Link></p></div>
    <dl class="panel mb-4 grid gap-4 p-4 sm:grid-cols-3 lg:grid-cols-5"><div v-for="[l, v] in [['Employees', totals.employees], ['Gross', money(totals.gross)], ['Deductions', money(totals.deductions)], ['Net pay', money(totals.net)], ['Employer contributions', money(totals.employer)]]" :key="String(l)"><dt class="text-sm text-muted-foreground">{{ l }}</dt><dd class="text-lg font-semibold">{{ v }}</dd></div></dl>
    <section v-if="workflow?.length" class="panel mb-4 p-4 text-sm"><h2 class="mb-2 font-semibold">Approval</h2><ul class="space-y-1"><li v-for="(w, i) in workflow" :key="i">{{ w.step }}, {{ w.assignee }}: <StatusBadge :value="w.status" /> <template v-if="w.comments">{{ w.comments }}</template></li></ul></section>
    <div class="panel overflow-x-auto"><table class="tbl"><thead><tr><th>Employee</th><th>Department</th><th class="num">Payable days</th><th class="num">Loss of pay</th><th class="num">Gross</th><th class="num">Deductions</th><th class="num">Net pay</th><th>Status</th></tr></thead><tbody><tr v-for="s in slips.data" :key="s.id"><td><Link :href="`/payslips/${s.id}`" class="font-medium hover:underline">{{ s.name }}</Link> <span class="text-muted-foreground">{{ s.code }}</span></td><td>{{ s.department }}</td><td class="num">{{ num(s.payable_days) }}</td><td class="num">{{ num(s.lop_days) }}</td><td class="num">{{ money(s.gross_earnings) }}</td><td class="num">{{ money(s.total_deductions) }}</td><td class="num font-semibold">{{ money(s.net_pay) }}</td><td><StatusBadge :value="s.status" /></td></tr></tbody></table><p v-if="!slips.data.length" class="p-8 text-sm text-muted-foreground">Payslips appear after calculation.</p><Pager :page="slips" /></div>
</template>
