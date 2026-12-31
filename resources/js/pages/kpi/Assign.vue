<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
const props = defineProps<{ templates: any[]; people: any[]; month: string; employee: number | null }>();
const form = useForm<{ kpi_template_id: number | null; employees: number[]; month: string; values: Record<number, { target: string | null; weightage: string }> }>({ kpi_template_id: null, employees: props.employee ? [props.employee] : [], month: props.month, values: {} });
const template = computed(() => props.templates.find((t) => t.id === form.kpi_template_id));
watch(template, (t) => (form.values = Object.fromEntries((t?.items ?? []).map((i: any) => [i.id, { target: i.target, weightage: String(Number(i.weightage)) }]))));
const total = computed(() => Math.round(Object.values(form.values).reduce((a, v) => a + (Number(v.weightage) || 0), 0) * 100) / 100);
const q = ref('');
const shown = computed(() => props.people.filter((p) => `${p.name} ${p.department}`.toLowerCase().includes(q.value.toLowerCase())));
const message = ref('');
async function previous() {
    const r = await fetch(`/kpi/previous?template=${form.kpi_template_id}&employee=${form.employees[0]}&month=${form.month}`, { headers: { Accept: 'application/json' } });
    const data = r.ok ? await r.json() : {};
    message.value = Object.keys(data).length ? 'Filled from last month.' : 'This person had no sheet for this KPI last month.';
    for (const [id, v] of Object.entries<any>(data)) form.values[Number(id)] = { target: v.target, weightage: String(Number(v.weightage)) };
}
</script>

<template>
    <PageHeader title="Assign KPI" :crumbs="[{ label: 'KPI team results', href: '/kpi/team' }]" />
    <form class="grid gap-4 lg:grid-cols-[1fr_20rem]" @submit.prevent="form.post('/kpi/assign')">
        <section class="panel p-4"><div class="grid gap-4 sm:grid-cols-[1fr_11rem]"><label class="text-sm font-medium">KPI template<select v-model="form.kpi_template_id" class="field mt-1" required><option :value="null">Choose</option><option v-for="t in templates" :key="t.id" :value="t.id">{{ t.name }}{{ t.department ? ` (${t.department})` : '' }}</option></select></label><label class="text-sm font-medium">Month<input v-model="form.month" type="month" class="field mt-1" required /></label></div>
            <template v-if="template"><table class="tbl mt-4"><thead><tr><th>Parameter</th><th class="w-44">Target</th><th class="w-28">Weightage %</th></tr></thead><tbody><tr v-for="i in template.items" :key="i.id"><td>{{ i.parameter }}<span v-if="i.category" class="block text-xs text-muted-foreground">{{ i.category }}</span></td><td><input v-if="form.values[i.id]" v-model="form.values[i.id].target" class="field" :aria-label="`Target for ${i.parameter}`" /></td><td><input v-if="form.values[i.id]" v-model="form.values[i.id].weightage" class="field" inputmode="decimal" :aria-label="`Weightage for ${i.parameter}`" /></td></tr></tbody></table>
                <div class="mt-3 flex flex-wrap items-center gap-3 text-sm"><Button type="button" size="sm" variant="outline" :disabled="form.employees.length !== 1" @click="previous">Same as previous month</Button><span class="text-muted-foreground" role="status">{{ message || (form.employees.length !== 1 ? 'Choose one person to copy last month' : '') }}</span><b class="ml-auto" :class="total === 100 ? 'text-good' : 'text-destructive'">Total {{ total }}%<template v-if="total !== 100">, must be 100%</template></b></div></template>
            <p v-else class="mt-4 text-sm text-muted-foreground">Choose a template to set targets.</p><p v-for="(e, k) in form.errors" :key="k" class="mt-2 text-sm text-destructive" role="alert">{{ e }}</p></section>
        <section class="panel flex max-h-[70vh] flex-col p-4"><h2 class="mb-2 text-sm font-semibold">People ({{ form.employees.length }} chosen)</h2><input v-model="q" type="search" class="field mb-2" placeholder="Find" aria-label="Find people" /><ul class="min-h-0 flex-1 overflow-auto text-sm"><li v-for="p in shown" :key="p.id"><label class="flex items-center gap-2 rounded px-1 py-1.5 hover:bg-accent"><input v-model="form.employees" type="checkbox" :value="p.id" class="size-4 accent-primary" /><span>{{ p.name }}<span class="text-muted-foreground">, {{ p.department }}</span></span></label></li></ul><Button type="submit" class="mt-3" :disabled="form.processing || !form.employees.length || total !== 100">Assign</Button></section>
    </form>
</template>
