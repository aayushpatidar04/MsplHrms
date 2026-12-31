<script setup lang="ts">
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pager from '@/components/Pager.vue';
import RelationSelect from '@/components/RelationSelect.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useApp } from '@/composables/useApp';
import { useLive } from '@/composables/useRealtime';
import { datetime, money, num } from '@/lib/format';
import type { Page } from '@/types';
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{ tasks: Page<any>; recent?: any[]; types: { key: string; label: string }[] }>();
useLive(['approvals', 'workflow'], ['tasks', 'recent']);
const { page } = useApp();
const picked = ref<number[]>([]);
const ask = ref<{ task: any; action: string } | null>(null);
const comments = ref('');
const delegate = ref<number | null>(null);
const type = computed(() => new URLSearchParams(page.url.split('?')[1] ?? '').get('type') ?? '');
const labels: Record<string, string> = { reject: 'Reject', return: 'Return for correction', clarify: 'Ask a question', delegate: 'Pass to someone else' };
const approve = (t: any) => router.post(`/approvals/${t.id}/approve`, {}, { preserveScroll: true });
function open(task: any, action: string) { comments.value = ''; delegate.value = null; ask.value = { task, action }; }
const send = () => router.post(`/approvals/${ask.value!.task.id}/${ask.value!.action}`, { comments: comments.value, user_id: delegate.value }, { preserveScroll: true, onSuccess: () => (ask.value = null) });
const bulk = () => router.post('/approvals/bulk', { ids: picked.value }, { preserveScroll: true, onSuccess: () => (picked.value = []) });
</script>

<template>
    <PageHeader title="My approvals">
        <select class="field w-52" aria-label="Type of request" :value="type" @change="router.get('/approvals', ($event.target as HTMLSelectElement).value ? { type: ($event.target as HTMLSelectElement).value } : {}, { preserveState: true })"><option value="">All requests</option><option v-for="t in types" :key="t.key" :value="t.key">{{ t.label }}</option></select>
        <Button v-if="picked.length" @click="bulk">Approve {{ picked.length }} selected</Button>
        <Button variant="outline" as-child><Link href="/r/approval_delegations">Going away? Delegate</Link></Button>
    </PageHeader>
    <div class="panel divide-y">
        <article v-for="t in tasks.data" :key="t.id" class="flex flex-wrap items-center gap-x-4 gap-y-3 p-4">
            <input v-model="picked" type="checkbox" :value="t.id" class="size-4 accent-primary" :aria-label="`Select ${t.title}`" />
            <div class="min-w-60 flex-1"><Link :href="t.link" class="font-medium hover:underline">{{ t.title }}</Link><p class="text-sm text-muted-foreground">{{ t.type_label }}<template v-if="t.employee && !t.title.includes(t.employee)">, {{ t.employee }}</template>. Raised by {{ t.raised_by }} on {{ datetime(t.submitted_at) }}<template v-if="t.delegated">. Passed to you</template></p></div>
            <div class="text-sm"><b v-if="t.amount">{{ money(t.amount) }}</b><b v-else-if="t.days">{{ num(t.days) }} day(s)</b><p :class="t.overdue ? 'font-medium text-destructive' : 'text-muted-foreground'">{{ t.overdue ? 'Overdue since' : 'Due' }} {{ datetime(t.due_at) }}</p></div>
            <div class="flex flex-wrap gap-2"><Button size="sm" @click="approve(t)">{{ t.processing ? 'Complete' : 'Approve' }}</Button><Button v-for="a in ['return', 'reject', 'clarify', 'delegate']" :key="a" size="sm" variant="outline" @click="open(t, a)">{{ { return: 'Return', reject: 'Reject', clarify: 'Ask', delegate: 'Pass on' }[a] }}</Button></div>
        </article>
        <p v-if="!tasks.data.length" class="p-8 text-sm text-muted-foreground">Nothing is waiting for you.</p>
        <Pager :page="tasks" />
    </div>
    <section v-if="recent?.length" class="panel mt-4 overflow-x-auto"><h2 class="px-4 py-3 text-sm font-semibold">Decided recently</h2><table class="tbl border-t"><tbody><tr v-for="r in recent" :key="r.id"><td><Link :href="r.link" class="hover:underline">{{ r.title }}</Link></td><td><StatusBadge :value="r.decision" /></td><td class="num">{{ datetime(r.acted_at) }}</td></tr></tbody></table></section>
    <Modal :open="!!ask" :title="ask ? labels[ask.action] : ''" :description="ask?.task.title" @update:open="(v) => !v && (ask = null)">
        <form class="space-y-4" @submit.prevent="send"><div v-if="ask?.action === 'delegate'"><label class="mb-1 block text-sm font-medium" for="to">Pass to</label><RelationSelect id="to" v-model="delegate" table="users" required /></div><div><label for="why" class="mb-1 block text-sm font-medium">{{ ask?.action === 'delegate' ? 'Note (optional)' : ask?.action === 'clarify' ? 'Your question' : 'Reason (the requester sees this)' }}</label><textarea id="why" v-model="comments" class="field" :required="ask?.action !== 'delegate'" /></div><p v-if="page.props.errors.comments" class="text-sm text-destructive">{{ page.props.errors.comments }}</p><Button type="submit" :variant="ask?.action === 'reject' ? 'destructive' : 'default'">{{ ask ? labels[ask.action] : '' }}</Button></form>
    </Modal>
</template>
