<script setup lang="ts">
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { useLive } from '@/composables/useRealtime';
import { date, month, num } from '@/lib/format';
import { Link, router } from '@inertiajs/vue3';
import { Paperclip } from '@lucide/vue';
import { ref, watch } from 'vue';
const props = defineProps<{ people: any[]; employee: number | null; entries: any[] }>();
useLive(['kpi'], ['people', 'entries']);
const picked = ref<number[]>([]);
watch(() => props.employee, () => (picked.value = []));
const declining = ref<number[] | null>(null);
const note = ref('');
const decide = (ids: number[], approve: boolean) => router.post('/kpi/review', { ids, approve, note: note.value || null }, { preserveScroll: true, onSuccess: () => { picked.value = []; declining.value = null; note.value = ''; } });
</script>

<template>
    <PageHeader title="Review KPI entries" />
    <div class="grid gap-4 lg:grid-cols-[17rem_1fr]">
        <nav class="panel h-fit max-h-[70vh] divide-y overflow-auto" aria-label="People with entries to review"><Link v-for="p in people" :key="p.id" :href="`/kpi/review?employee=${p.id}`" preserve-state class="block px-4 py-2.5 hover:bg-accent" :class="employee === p.id && 'bg-accent'"><span class="flex justify-between font-medium"><span>{{ p.name }}</span><span>{{ p.count }}</span></span><span class="text-xs text-muted-foreground">{{ p.months.slice(-3).map(month).join(', ') }}</span></Link><p v-if="!people.length" class="p-6 text-sm text-muted-foreground">Every entry has been reviewed.</p></nav>
        <section v-if="employee && entries.length" class="panel overflow-x-auto"><div class="flex flex-wrap items-center gap-2 border-b p-3"><Button size="sm" :disabled="!picked.length" @click="decide(picked, true)">Approve {{ picked.length || '' }}</Button><Button size="sm" variant="outline" :disabled="!picked.length" @click="declining = picked">Decline {{ picked.length || '' }}</Button><button class="link ml-auto text-sm" @click="picked = picked.length === entries.length ? [] : entries.map((e) => e.id)">{{ picked.length === entries.length ? 'Clear selection' : 'Select all' }}</button></div>
            <table class="tbl"><thead><tr><th class="w-8"><span class="sr-only">Select</span></th><th>Date</th><th>Parameter</th><th class="num">Achieved</th><th class="num">Target</th><th class="num">Approved so far</th><th>Proof</th><th><span class="sr-only">Decide</span></th></tr></thead><tbody><tr v-for="e in entries" :key="e.id"><td><input v-model="picked" type="checkbox" :value="e.id" class="size-4 accent-primary" :aria-label="`Select ${e.parameter}, ${e.date}`" /></td><td class="whitespace-nowrap">{{ date(e.date) }}</td><td>{{ e.parameter }}</td><td class="num font-semibold">{{ e.value }}</td><td class="num">{{ e.target }}</td><td class="num">{{ num(e.achieved) }}</td><td><a v-for="p in e.proof" :key="p.url" :href="p.url" target="_blank" rel="noopener" class="link mr-2 inline-flex items-center gap-1"><Paperclip class="size-3.5" />{{ p.name }}</a><span v-if="!e.proof.length" class="text-muted-foreground">None</span></td><td class="whitespace-nowrap"><Button size="sm" variant="ghost" @click="decide([e.id], true)">Approve</Button><Button size="sm" variant="ghost" @click="declining = [e.id]">Decline</Button></td></tr></tbody></table></section>
        <p v-else-if="people.length" class="panel p-8 text-sm text-muted-foreground">Choose a person to see their entries.</p>
    </div>
    <Modal :open="!!declining" title="Decline" description="The employee sees your reason and can correct the entry." @update:open="(v) => !v && (declining = null)"><form class="space-y-4" @submit.prevent="decide(declining!, false)"><label class="block text-sm font-medium">Reason<textarea v-model="note" class="field mt-1" required /></label><Button type="submit" variant="destructive">Decline {{ declining?.length }}</Button></form></Modal>
</template>
