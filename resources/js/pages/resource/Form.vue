<script setup lang="ts">
import FieldInput from '@/components/FieldInput.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import type { Column, Meta, Row } from '@/types';
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{ meta: Meta; fields: Column[]; record: Row | null; prefill: Record<string, string> }>();
const initial = (f: Column) => {
    const v = props.record?.[f.name];
    if (f.type === 'file') return undefined;
    if (props.record) return f.type === 'relation' ? (v?.id ?? null) : f.type === 'datetime' && v ? new Date(new Date(v).getTime() + 330 * 60000).toISOString().slice(0, 16) : f.type === 'time' ? v?.slice(0, 5) : v;
    const pre = props.prefill?.[f.name];
    if (pre !== undefined) return f.type === 'relation' ? Number(pre) : pre;
    return f.type === 'boolean' ? f.default === '1' : f.type === 'enum' ? (f.default ?? null) : null;
};
// Kept one level down: a field may be called "progress" or "errors", names the form object itself uses.
const form = useForm<{ values: Record<string, any> }>({ values: Object.fromEntries(props.fields.map((f) => [f.name, initial(f)])) });
const errors = computed(() => form.errors as Record<string, string>);
const list = `/r/${props.meta.key}`;
const back = props.prefill?._back ?? (props.record ? `${list}/${props.record.id}` : list);
function save() {
    form.transform(({ values: d }) => {
        const out: Record<string, any> = {};
        for (const f of props.fields) {
            let v = d[f.name];
            if (f.type === 'file' && !v) continue;
            // Times are entered in India time and stored in UTC.
            if (f.type === 'datetime' && v) v = new Date(`${v.slice(0, 16)}:00+05:30`).toISOString().slice(0, 19).replace('T', ' ');
            if (typeof v === 'number' && ['money', 'decimal', 'decimal4'].includes(f.type)) v = String(v);
            if (f.type === 'boolean') v = v ? 1 : 0;
            out[f.name] = v ?? null;
        }
        if (props.prefill?._back) out._back = props.prefill._back;
        return out;
    }).post(props.record ? `${list}/${props.record.id}` : list, { preserveScroll: true, forceFormData: props.fields.some((f) => f.type === 'file') });
}
</script>

<template>
    <PageHeader :title="record ? `Edit ${meta.label.toLowerCase()}` : `Add: ${meta.label.toLowerCase()}`" :crumbs="[{ label: meta.label, href: list }]" />
    <form class="panel max-w-4xl p-4 sm:p-5" novalidate @submit.prevent="save">
        <div class="grid gap-x-5 gap-y-4 sm:grid-cols-2"><FieldInput v-for="f in fields" :key="f.name" v-model="form.values[f.name]" :field="f" :error="errors[f.name]" :current="record?.[f.name]" /></div>
        <p v-if="errors.form" class="mt-4 text-sm text-destructive" role="alert">{{ errors.form }}</p>
        <div class="mt-6 flex gap-2"><Button type="submit" :disabled="form.processing">Save</Button><Button variant="outline" as-child><Link :href="back">Cancel</Link></Button></div>
        <p v-if="meta.workflow && !record" class="mt-3 text-sm text-muted-foreground">This saves a draft. You can check it and send it for approval on the next screen.</p>
    </form>
</template>
