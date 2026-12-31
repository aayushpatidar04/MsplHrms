<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { money, month, num } from '@/lib/format';
import { Link } from '@inertiajs/vue3';
defineProps<{ slips: any[] }>();
</script>

<template>
    <PageHeader title="My payslips" />
    <div class="panel overflow-x-auto"><table v-if="slips.length" class="tbl"><thead><tr><th>Month</th><th class="num">Payable days</th><th class="num">Earnings</th><th class="num">Deductions</th><th class="num">Net pay</th><th></th></tr></thead><tbody><tr v-for="s in slips" :key="s.id"><td><Link :href="`/payslips/${s.id}`" class="font-medium hover:underline">{{ month(s.month) }}</Link></td><td class="num">{{ num(s.payable_days) }}</td><td class="num">{{ money(s.gross_earnings) }}</td><td class="num">{{ money(s.total_deductions) }}</td><td class="num font-semibold">{{ money(s.net_pay) }}</td><td class="num"><a :href="`/payslips/${s.id}/pdf`" class="link">PDF</a></td></tr></tbody></table><p v-else class="p-8 text-sm text-muted-foreground">Payslips appear here when Finance publishes them.</p></div>
</template>
