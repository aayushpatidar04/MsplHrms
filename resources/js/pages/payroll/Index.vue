<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import Pager from '@/components/Pager.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { date, money, month as label } from '@/lib/format';
import { Link, router, useForm } from '@inertiajs/vue3';
const props = defineProps<{ periods: any; companies: any[]; month: string; can: any }>();
const form = useForm({ company_id: props.companies[0]?.id, month: props.month });
</script>

<template>
    <PageHeader title="Payroll runs" />
    <form v-if="can.create" class="panel mb-4 flex flex-wrap items-end gap-3 p-4" @submit.prevent="form.post('/payroll')"><label v-if="companies.length > 1" class="text-sm font-medium">Company<select v-model="form.company_id" class="field mt-1"><option v-for="c in companies" :key="c.id" :value="c.id">{{ c.name }}</option></select></label><label class="text-sm font-medium">Month<input v-model="form.month" type="month" class="field mt-1" required /></label><Button type="submit" :disabled="form.processing">Open month</Button></form>
    <div class="panel overflow-x-auto"><table class="tbl"><thead><tr><th>Month</th><th>Company</th><th>Status</th><th class="num">Employees</th><th class="num">Net pay</th><th>Pay date</th></tr></thead><tbody><tr v-for="p in periods.data" :key="p.id" class="cursor-pointer hover:bg-accent/60" @click="router.visit(`/payroll/${p.id}`)"><td><Link :href="`/payroll/${p.id}`" class="font-medium hover:underline" @click.stop>{{ label(p.month) }}</Link></td><td>{{ p.company.name }}</td><td><StatusBadge :value="p.status" /></td><td class="num">{{ p.payslips_count }}</td><td class="num">{{ money(p.payslips_sum_net_pay) }}</td><td>{{ date(p.pay_date) }}</td></tr></tbody></table><p v-if="!periods.data.length" class="p-8 text-sm text-muted-foreground">No payroll has been opened yet. Lock attendance for the month, then open it here.</p><Pager :page="periods" /></div>
</template>
