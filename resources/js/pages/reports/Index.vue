<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { useLive } from '@/composables/useRealtime';
import { datetime, words } from '@/lib/format';
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
const props = defineProps<{ reports: { key: string; title: string }[]; runs: any[] }>();
useLive(['report'], ['runs']);
const q = ref('');
const list = computed(() => props.reports.filter((r) => r.title.toLowerCase().includes(q.value.toLowerCase())));
</script>

<template>
    <PageHeader title="Reports"><input v-model="q" type="search" class="field w-56" placeholder="Find a report" aria-label="Find a report" /></PageHeader>
    <div class="grid items-start gap-4 lg:grid-cols-[1fr_22rem]"><ul class="panel columns-1 gap-0 p-2 sm:columns-2"><li v-for="r in list" :key="r.key"><Link :href="`/reports/${r.key}`" class="block rounded px-3 py-2 hover:bg-accent">{{ r.title }}</Link></li><li v-if="!list.length" class="p-3 text-sm text-muted-foreground">No report matches.</li></ul>
        <section class="panel p-4"><h2 class="mb-2 text-sm font-semibold">Recent files</h2><ul class="divide-y text-sm"><li v-for="r in runs" :key="r.id" class="flex justify-between gap-3 py-2"><span>{{ words(r.report_key) }} <span class="text-muted-foreground">{{ r.format.toUpperCase() }}, {{ datetime(r.created_at) }}</span></span><a v-if="r.status === 'ready' && r.path" :href="`/reports/files/${r.id}`" class="link">Download</a><StatusBadge v-else :value="r.path ? r.status : r.status === 'ready' ? 'expired' : r.status" /></li></ul><p v-if="!runs.length" class="text-sm text-muted-foreground">Exported files appear here for three days.</p></section></div>
</template>
