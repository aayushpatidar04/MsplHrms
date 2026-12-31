<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { words } from '@/lib/format';
import { router, useForm } from '@inertiajs/vue3';
const props = defineProps<{ company: number; branch: number | null; companies: any[]; branches: any[]; groups: Record<string, any[]>; can: any }>();
const form = useForm<{ company: number; branch: number | null; values: Record<string, any> }>({ company: props.company, branch: props.branch, values: Object.fromEntries(Object.entries(props.groups).flatMap(([g, rows]) => rows.map((r) => [`${g}.${r.key}`, r.value]))) });
const go = (company: number, branch: number | null) => router.get('/admin/settings', branch ? { company, branch } : { company });
</script>

<template>
    <PageHeader title="Policy settings"><select v-if="companies.length > 1" class="field w-44" aria-label="Company" :value="company" @change="go(Number(($event.target as HTMLSelectElement).value), null)"><option v-for="c in companies" :key="c.id" :value="c.id">{{ c.name }}</option></select><select class="field w-52" aria-label="Applies to" :value="branch ?? ''" @change="go(company, Number(($event.target as HTMLSelectElement).value) || null)"><option value="">Whole company</option><option v-for="b in branches" :key="b.id" :value="b.id">Only {{ b.name }}</option></select><Button v-if="can.edit" :disabled="form.processing || !form.isDirty" @click="form.post('/admin/settings', { preserveScroll: true })">Save settings</Button></PageHeader>
    <div class="grid items-start gap-4 lg:grid-cols-2"><section v-for="(rows, g) in groups" :key="g" class="panel p-4"><h2 class="mb-2 text-sm font-semibold">{{ g === 'kpi' ? 'KPI' : words(String(g)) }}</h2><div v-for="r in rows" :key="r.key" class="flex items-center justify-between gap-4 border-t py-2 text-sm"><label :for="`${g}-${r.key}`">{{ r.label }}</label><input v-if="r.type === 'boolean'" :id="`${g}-${r.key}`" v-model="form.values[`${g}.${r.key}`]" type="checkbox" class="size-4 accent-primary" :disabled="!can.edit" /><input v-else :id="`${g}-${r.key}`" v-model="form.values[`${g}.${r.key}`]" class="field w-28 text-right" :type="r.type === 'integer' ? 'number' : 'text'" :disabled="!can.edit" /></div></section></div>
</template>
