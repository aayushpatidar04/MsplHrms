<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { useLive } from '@/composables/useRealtime';
import { time, words } from '@/lib/format';
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
const props = defineProps<{ date: string; rows: any[] }>();
useLive(['attendance', 'field'], ['rows']);
const status = ref('');
const q = ref('');
const counts = computed(() => props.rows.reduce((a: Record<string, number>, r) => ((a[r.status] = (a[r.status] ?? 0) + 1), a), {}));
const list = computed(() => props.rows.filter((r) => (!status.value || r.status === status.value) && `${r.name} ${r.code}`.toLowerCase().includes(q.value.toLowerCase())));
</script>

<template>
    <PageHeader title="Live attendance"><input type="search" v-model="q" class="field w-48" placeholder="Find a person" aria-label="Find a person" /><input type="date" class="field w-40" aria-label="Date" :value="date" @change="router.get('/attendance/live', { date: ($event.target as HTMLInputElement).value })" /></PageHeader>
    <div class="mb-3 flex flex-wrap gap-2" role="group" aria-label="Filter by status"><button class="rounded border bg-card px-3 py-1.5 text-sm" :class="!status && 'border-primary font-medium'" :aria-pressed="!status" @click="status = ''">Everyone {{ rows.length }}</button><button v-for="(n, s) in counts" :key="s" class="rounded border bg-card px-3 py-1.5 text-sm" :class="status === s && 'border-primary'" :aria-pressed="status === s" @click="status = status === s ? '' : String(s)"><StatusBadge :value="String(s)" /> {{ n }}</button></div>
    <div class="panel overflow-x-auto"><table class="tbl"><thead><tr><th>Name</th><th>Department</th><th>Branch</th><th>Status</th><th>In</th><th>Out</th><th>Late</th><th>Where</th></tr></thead><tbody><tr v-for="r in list" :key="r.id"><td><Link :href="`/r/employees/${r.id}`" class="font-medium hover:underline">{{ r.name }}</Link> <span class="text-muted-foreground">{{ r.code }}</span></td><td>{{ r.department }}</td><td>{{ r.branch }}</td><td><StatusBadge :value="r.status" /></td><td>{{ time(r.first_in) }}</td><td>{{ time(r.last_out) }}</td><td>{{ r.late ? `${r.late} min` : '' }}</td><td>{{ r.place ?? (r.geofence === 'outside' ? 'Outside approved locations' : r.source ? words(r.source) : '') }}</td></tr></tbody></table><p v-if="!list.length" class="p-8 text-sm text-muted-foreground">Nobody matches.</p></div>
</template>
