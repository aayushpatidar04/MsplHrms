<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import RelationSelect from '@/components/RelationSelect.vue';
import { Button } from '@/components/ui/button';
import { money } from '@/lib/format';
import { router } from '@inertiajs/vue3';
import { Printer } from '@lucide/vue';
import { reactive } from 'vue';
const props = defineProps<{ title: string; columns: Record<string, string>; rows: any[][]; more: boolean; filters: Record<string, any> }>();
const url = window.location.pathname;
const f = reactive<Record<string, any>>({ ...props.filters });
const formats = Object.values(props.columns);
const right = (t: string) => ['int', 'num', 'money'].includes(t);
</script>

<template>
    <PageHeader :title="title" :crumbs="[{ label: 'Reports', href: '/reports' }]"><Button variant="outline" @click="router.post(`${url}/export`, { ...f, format: 'xlsx' })">Excel</Button><Button variant="outline" @click="router.post(`${url}/export`, { ...f, format: 'pdf' })">PDF</Button><Button variant="outline" size="icon" aria-label="Print" onclick="window.print()"><Printer /></Button></PageHeader>
    <form class="panel mb-4 flex flex-wrap items-end gap-3 p-3 text-sm" data-chrome @submit.prevent="router.get(url, f, { preserveState: true })"><label>Month<input v-model="f.month" type="month" class="field" /></label><label>From<input v-model="f.from" type="date" class="field" /></label><label>To<input v-model="f.to" type="date" class="field" /></label><label class="w-44">Branch<RelationSelect v-model="f.branch_id" table="branches" placeholder="All" /></label><label class="w-48">Department<RelationSelect v-model="f.department_id" table="departments" placeholder="All" /></label><label class="w-52">Employee<RelationSelect v-model="f.employee_id" table="employees" placeholder="All" /></label><label>Status<input v-model="f.status" class="field w-32" /></label><Button type="submit">Show</Button></form>
    <div class="panel overflow-x-auto"><table class="tbl"><thead><tr><th v-for="(t, h) in columns" :key="h" :class="right(t) && 'num'">{{ h }}</th></tr></thead><tbody><tr v-for="(r, i) in rows" :key="i"><td v-for="(v, j) in r" :key="j" :class="right(formats[j]) && 'num'">{{ formats[j] === 'money' ? money(v) : v }}</td></tr></tbody></table><p v-if="!rows.length" class="p-8 text-sm text-muted-foreground">No data for these filters.</p></div>
    <p v-if="more" class="mt-2 text-sm text-muted-foreground">The first 500 rows are shown. Excel contains everything.</p>
</template>
