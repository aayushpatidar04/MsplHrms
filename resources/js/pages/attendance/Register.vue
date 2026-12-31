<script setup lang="ts">
import MonthPicker from '@/components/MonthPicker.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pager from '@/components/Pager.vue';
import { Button } from '@/components/ui/button';
import { month as label, num, words } from '@/lib/format';
import { router } from '@inertiajs/vue3';
const props = defineProps<{ month: string; days: number; people: any; companies: any[]; can: any }>();
const code: Record<string, [string, string]> = { present: ['P', 'text-good'], half_day: ['H', 'text-warn'], absent: ['A', 'text-destructive font-semibold'], missing_punch: ['M', 'text-destructive'], leave: ['L', 'text-info'], holiday: ['HD', 'text-muted-foreground'], weekly_off: ['WO', 'text-muted-foreground'], outdoor_duty: ['OD', 'text-good'], wfh: ['WH', 'text-good'] };
const lock = (c: any) => confirm(c.locked ? `Unlock ${label(props.month)} for ${c.name}? Payroll must be recalculated afterwards.` : `Lock ${label(props.month)} for ${c.name}? Nobody can change attendance after this.`) && router.post(`/attendance/${c.locked ? 'unlock' : 'lock'}`, { company_id: c.id, month: props.month }, { preserveScroll: true });
</script>

<template>
    <PageHeader title="Monthly register"><MonthPicker :model-value="month" @update:model-value="(m) => router.get('/attendance/register', { month: m })" /><template v-for="c in companies" :key="c.id"><Button v-if="c.locked ? can.unlock : can.lock" variant="outline" @click="lock(c)">{{ c.locked ? 'Unlock' : 'Lock' }} {{ c.name }}</Button></template></PageHeader>
    <div class="panel overflow-x-auto"><table class="tbl text-xs"><thead><tr><th class="sticky left-0 z-10">Employee</th><th v-for="d in days" :key="d" class="!px-1 text-center">{{ d }}</th><th class="num">Payable</th></tr></thead><tbody><tr v-for="p in people.data" :key="p.id"><td class="sticky left-0 z-10 whitespace-nowrap bg-card">{{ p.name }} <span class="text-muted-foreground">{{ p.code }}</span></td><td v-for="d in days" :key="d" class="!px-1 text-center" :class="code[p.days[d]]?.[1]" :title="p.days[d] ? `${d}: ${words(p.days[d])}` : undefined">{{ code[p.days[d]]?.[0] ?? '' }}</td><td class="num font-semibold">{{ num(p.payable) }}</td></tr></tbody></table><Pager :page="people" /></div>
    <p class="mt-3 text-sm text-muted-foreground"><span v-for="(v, k) in code" :key="k" class="mr-4 inline-block"><b :class="v[1]">{{ v[0] }}</b> {{ words(String(k)) }}</span></p>
</template>
