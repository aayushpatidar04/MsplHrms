<script setup lang="ts">
import CellValue from '@/components/CellValue.vue';
import FieldInput from '@/components/FieldInput.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useApp } from '@/composables/useApp';
import { useLive } from '@/composables/useRealtime';
import { datetime, words } from '@/lib/format';
import type { Column, Meta, Row } from '@/types';
import { Deferred, Link, router, useForm } from '@inertiajs/vue3';
import { FileDown, Paperclip, Pencil, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';

const props = defineProps<{ meta: Meta; record: Row; title: string; columns: Column[]; can: Record<string, boolean>; actions: { name: string; label: string; fields: Record<string, string> }[]; workflow: any; comments: any[]; attachments: any[]; children?: any[] }>();
const { can: allowed, auth, page } = useApp();
useLive(['approvals', 'workflow'], ['record', 'workflow', 'can', 'actions']);
const url = computed(() => `/r/${props.meta.key}/${props.record.id}`);
const facts = computed(() => props.columns.filter((c) => !['longtext', 'json'].includes(c.type) && !/^legacy_/.test(c.name) && (props.record[c.name] !== null || ['string', 'relation'].includes(c.type))));
const long = computed(() => props.columns.filter((c) => ['longtext', 'json'].includes(c.type) && props.record[c.name]));
const post = (path: string, data = {}) => router.post(url.value + path, data, { preserveScroll: true });
const dialog = ref<any>(null);
const form = ref<Record<string, any>>({});
const errors = computed(() => page.props.errors ?? {});
const roles = ['executive', 'field_engineer', 'functional_manager', 'department_head', 'hr_admin', 'finance_admin', 'payroll_admin', 'it_admin', 'auditor', 'management'];
const field = (name: string, type: string): Column => (type === 'employee' ? { name, label: 'Employee', type: 'relation', table: 'employees', required: true } : type === 'role' ? { name, label: 'Role', type: 'enum', options: roles, required: true, default: 'executive' } : { name, label: words(name), type });
function start(a: any) {
    if (!Object.keys(a.fields).length) return confirm(`${a.label}?`) && post(`/actions/${a.name}`);
    form.value = a.fields.role ? { role: 'executive', email: props.record.work_email } : {};
    dialog.value = a;
}
const run = () => router.post(`${url.value}/actions/${dialog.value.name}`, form.value, { preserveScroll: true, onSuccess: () => (dialog.value = null) });
const comment = useForm({ body: '' });
const mine = computed(() => props.workflow?.steps.find((s: any) => s.status === 'pending' && s.assignee_id === auth.value.id));
</script>

<template>
    <PageHeader :title="title" :crumbs="[{ label: meta.label, href: `/r/${meta.key}` }]">
        <template #sub><StatusBadge v-if="record.status" :value="record.status" class="mt-1 text-sm" /></template>
        <Button v-if="mine" as-child><Link href="/approvals">Decide in My approvals</Link></Button>
        <Button v-if="props.can.submit" @click="post('/submit')">Send for approval</Button>
        <Button v-for="a in actions" :key="a.name" variant="outline" @click="start(a)">{{ a.label }}</Button>
        <Button v-if="meta.key === 'letters'" variant="outline" as="a" :href="`/files/letters/${record.id}`"><FileDown />PDF</Button>
        <Button v-if="meta.key === 'policies'" variant="outline" as-child><Link :href="`/policies/${record.id}`">Read and accept</Link></Button>
        <Button v-if="meta.key === 'surveys'" variant="outline" as-child><Link :href="`/surveys/${record.id}`">Answer</Link></Button>
        <Button v-if="meta.key === 'appraisal_cycles' && allowed('appraisal.create')" variant="outline" @click="router.post(`/admin/appraisal-cycles/${record.id}/open`)">Open appraisals for everyone</Button>
        <Button v-if="props.can.withdraw || props.can.cancel_leave" variant="outline" @click="post('/withdraw')">{{ props.can.cancel_leave ? 'Cancel leave' : 'Withdraw' }}</Button>
        <Button v-if="props.can.deactivate" variant="outline" @click="post('/deactivate')">Deactivate</Button>
        <Button v-if="props.can.edit" variant="outline" as-child><Link :href="`${url}/edit`"><Pencil />Edit</Link></Button>
    </PageHeader>
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <section class="panel p-4"><dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-3"><div v-for="c in facts" :key="c.name" :class="c.type === 'text' && 'sm:col-span-2 lg:col-span-3'"><dt class="text-muted-foreground">{{ c.label }}</dt><dd class="mt-0.5"><CellValue :column="c" :value="record[c.name]" :hidden="record._hidden?.includes(c.name)" /></dd></div></dl></section>
            <section v-for="c in long" :key="c.name" class="panel p-4"><h2 class="mb-2 text-sm font-semibold">{{ c.label }}</h2><div class="max-h-96 overflow-auto text-sm leading-relaxed"><CellValue :column="c" :value="record[c.name]" /></div></section>
            <Deferred data="children">
                <template #fallback><Skeleton class="h-28 w-full" /></template>
                <section v-for="k in children" :key="k.key" class="panel overflow-x-auto"><div class="flex items-center justify-between px-4 py-3"><h2 class="text-sm font-semibold">{{ k.label }}</h2><Link v-if="k.can_create" :href="`/r/${k.key}/create?${k.fk}=${record.id}&_back=${url}`" class="link inline-flex items-center gap-1 text-sm"><Plus class="size-3.5" />Add</Link></div>
                    <table v-if="k.rows.length" class="tbl border-t"><thead><tr><th v-for="c in k.columns" :key="c.name">{{ c.label }}</th></tr></thead><tbody><tr v-for="r in k.rows" :key="r.id" class="cursor-pointer hover:bg-accent/60" @click="router.visit(`/r/${k.key}/${r.id}`)"><td v-for="(c, i) in k.columns" :key="c.name"><Link v-if="i === 0" :href="`/r/${k.key}/${r.id}`" class="hover:underline" @click.stop><CellValue :column="c" :value="r[c.name]" :hidden="r._hidden?.includes(c.name)" plain /></Link><CellValue v-else :column="c" :value="r[c.name]" :hidden="r._hidden?.includes(c.name)" plain /></td></tr></tbody></table><p v-else class="border-t px-4 py-3 text-sm text-muted-foreground">None yet.</p></section>
            </Deferred>
        </div>
        <aside class="space-y-4">
            <section v-if="workflow" class="panel p-4"><h2 class="mb-3 text-sm font-semibold">Approval</h2>
                <ol class="space-y-3 border-l pl-4 text-sm"><li v-for="s in workflow.steps" :key="s.id"><div class="flex justify-between gap-2"><span class="font-medium">{{ s.step }}</span><StatusBadge :value="s.status" /></div><p class="text-muted-foreground">{{ s.assignee }}<template v-if="s.acted_at">, {{ datetime(s.acted_at) }}</template><template v-else-if="s.due_at">, due {{ datetime(s.due_at) }}</template></p><p v-if="s.comments">{{ s.comments }}</p></li></ol>
                <details class="mt-3 text-sm"><summary class="cursor-pointer text-muted-foreground">History</summary><ul class="mt-2 space-y-1"><li v-for="(h, i) in workflow.history" :key="i">{{ words(h.action) }} by {{ h.by }}, {{ datetime(h.at) }}<template v-if="h.comments">: {{ h.comments }}</template></li></ul></details></section>
            <section class="panel p-4"><h2 class="mb-2 text-sm font-semibold">Files</h2><ul class="space-y-1 text-sm"><li v-for="a in attachments" :key="a.id"><a :href="a.url" class="link inline-flex items-center gap-1"><Paperclip class="size-3.5" />{{ a.name }}</a></li></ul><label class="link mt-2 inline-block cursor-pointer text-sm">Attach a file<input type="file" class="sr-only" @change="router.post(`${url}/attachments`, { file: ($event.target as HTMLInputElement).files![0] }, { preserveScroll: true })" /></label></section>
            <section class="panel p-4"><h2 class="mb-2 text-sm font-semibold">Comments</h2><ul class="space-y-3 text-sm"><li v-for="c in comments" :key="c.id"><p class="text-muted-foreground"><b class="text-foreground">{{ c.by }}</b>, {{ datetime(c.at) }}</p><p class="whitespace-pre-line">{{ c.body }}</p></li></ul><form class="mt-3 space-y-2" @submit.prevent="comment.post(`${url}/comments`, { preserveScroll: true, onSuccess: () => comment.reset() })"><textarea v-model="comment.body" class="field" rows="2" aria-label="Write a comment" placeholder="Write a comment" required /><Button size="sm" variant="outline" type="submit" :disabled="comment.processing">Add comment</Button></form></section>
        </aside>
    </div>
    <Modal :open="!!dialog" :title="dialog?.label ?? ''" @update:open="(v) => !v && (dialog = null)"><form v-if="dialog" class="grid gap-4" @submit.prevent="run"><FieldInput v-for="(t, n) in dialog.fields" :key="n" v-model="form[n]" :field="field(String(n), String(t))" :error="errors[n]" /><div><Button type="submit">{{ dialog.label }}</Button></div></form></Modal>
</template>
