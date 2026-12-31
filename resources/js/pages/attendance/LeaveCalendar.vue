<script setup lang="ts">
import MonthPicker from '@/components/MonthPicker.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
const props = defineProps<{ month: string; leaves: any[]; holidays: any[] }>();
const cells = computed(() => {
    const [y, m] = props.month.split('-').map(Number);
    const lead = (new Date(Date.UTC(y, m - 1, 1)).getUTCDay() + 6) % 7;
    const days = new Date(Date.UTC(y, m, 0)).getUTCDate();
    return [...Array(lead).fill(null), ...Array.from({ length: days }, (_, i) => { const d = `${props.month}-${String(i + 1).padStart(2, '0')}`; return { d, n: i + 1, sunday: (lead + i) % 7 === 6, holiday: props.holidays.find((h) => h.holiday_date.slice(0, 10) === d)?.name, away: props.leaves.filter((l) => l.from_date <= d && l.to_date >= d) }; })];
});
</script>

<template>
    <PageHeader title="Leave calendar"><MonthPicker :model-value="month" @update:model-value="(m) => router.get('/leave/calendar', { month: m })" /><Button as-child><Link href="/r/leave_requests/create">Apply for leave</Link></Button></PageHeader>
    <div class="panel overflow-x-auto"><div class="grid min-w-[760px] grid-cols-7 text-sm"><div v-for="d in ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']" :key="d" class="border-b bg-muted px-2 py-1.5 font-medium text-muted-foreground">{{ d }}</div><div v-for="(c, i) in cells" :key="i" class="min-h-24 border-b border-r p-1.5" :class="c && (c.sunday || c.holiday) && 'bg-sunken'"><template v-if="c"><span class="text-muted-foreground">{{ c.n }}</span> <span v-if="c.holiday" class="text-xs font-medium">{{ c.holiday }}</span><ul class="mt-1 space-y-0.5 text-xs"><li v-for="l in c.away.slice(0, 5)" :key="l.id" class="truncate" :class="l.status !== 'approved' && 'italic text-muted-foreground'" :title="`${l.name}: ${l.type}${l.status !== 'approved' ? ' (awaiting approval)' : ''}`">{{ l.name }}<span class="text-muted-foreground">, {{ l.type }}</span></li><li v-if="c.away.length > 5" class="text-muted-foreground">{{ c.away.length - 5 }} more</li></ul></template></div></div></div>
    <p class="mt-2 text-sm text-muted-foreground">Names in italics are waiting for approval.</p>
</template>
