<script setup lang="ts">
import StatusBadge from '@/components/StatusBadge.vue';
import { month, num } from '@/lib/format';
import type { KpiSheet } from '@/types';
import { Paperclip } from '@lucide/vue';
import { computed } from 'vue';
const props = defineProps<{ sheet: KpiSheet }>();
const days = computed(() => { const [y, m] = props.sheet.month.split('-').map(Number); return new Date(Date.UTC(y, m, 0)).getUTCDate(); });
const tone: Record<string, string> = { approved: 'text-good', pending: 'text-warn', declined: 'text-destructive line-through' };
</script>

<template>
    <section class="panel">
        <div class="flex flex-wrap items-center gap-x-8 gap-y-3 p-4"><div class="mr-auto"><h2 class="font-semibold">{{ sheet.template }}</h2><p class="text-sm text-muted-foreground">{{ sheet.employee.name }}, {{ month(sheet.month) }}<template v-if="sheet.source === 'legacy'">, from the KPI software</template></p></div><p><span class="text-2xl font-semibold">{{ num(sheet.total_score) }}</span><span class="text-sm text-muted-foreground"> of 100</span></p><p><span class="text-2xl font-semibold">{{ num(sheet.rating) }}</span><span class="text-sm text-muted-foreground"> rating of 5</span></p><StatusBadge :value="sheet.status" /><div class="flex flex-wrap gap-2"><slot /></div></div>
        <div class="overflow-x-auto border-t"><table class="tbl text-xs"><thead><tr><th class="sticky left-0 z-10 min-w-52">Parameter</th><th class="num">Target</th><th class="num">Weight</th><th class="num">Achieved</th><th class="num">%</th><th class="num">Score</th><th v-for="d in days" :key="d" class="!px-1.5 text-center">{{ d }}</th></tr></thead><tbody><tr v-for="l in sheet.lines" :key="l.id"><td class="sticky left-0 z-10 bg-card text-sm">{{ l.parameter }}</td><td class="num">{{ l.target }}</td><td class="num">{{ num(l.weightage) }}%</td><td class="num">{{ l.achieved_text ?? Number(l.achieved_value).toLocaleString('en-IN') }}</td><td class="num">{{ num(l.achievement_percent) }}</td><td class="num font-semibold">{{ num(l.score) }}</td><td v-for="d in days" :key="d" class="!px-1.5 text-center"><template v-if="l.entries[d]"><span class="inline-block max-w-20 truncate align-bottom" :class="tone[l.entries[d].status]" :title="`${l.entries[d].value} (${l.entries[d].status})${l.entries[d].note ? `: ${l.entries[d].note}` : ''}`">{{ l.entries[d].value }}</span><a v-for="p in l.entries[d].proof" :key="p.url" :href="p.url" target="_blank" rel="noopener" :title="p.name" :aria-label="`Proof: ${p.name}`"><Paperclip class="ml-0.5 inline size-3" /></a></template></td></tr></tbody></table></div>
        <p class="px-4 py-2 text-xs text-muted-foreground"><span class="text-good">Green</span> is approved and counted, <span class="text-warn">amber</span> is waiting, <span class="text-destructive line-through">struck through</span> was declined.</p>
    </section>
</template>
