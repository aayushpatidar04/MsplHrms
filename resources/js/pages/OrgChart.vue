<script setup lang="ts">
import OrgNode from '@/components/OrgNode.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { computed, ref } from 'vue';
const props = defineProps<{ people: any[] }>();
const all = ref(false);
const kids = computed(() => props.people.reduce((m, p) => m.set(p.parent, [...(m.get(p.parent) ?? []), p]), new Map<number, any[]>()));
const ids = computed(() => new Set(props.people.map((p) => p.id)));
const roots = computed(() => props.people.filter((p) => !p.parent || !ids.value.has(p.parent)));
const top = computed(() => roots.value.filter((r) => r.level === 1 || kids.value.get(r.id)?.length));
const loose = computed(() => roots.value.filter((r) => !top.value.includes(r)));
</script>

<template>
    <PageHeader title="Organisation chart"><Button variant="outline" @click="all = !all">{{ all ? 'Collapse all' : 'Expand all' }}</Button></PageHeader>
    <div class="panel overflow-x-auto p-4"><ul><OrgNode v-for="r in top" :key="r.id" :node="r" :kids="kids" :depth="0" :all="all" /></ul></div>
    <section v-if="loose.length" class="panel mt-4 p-4"><h2 class="mb-2 text-sm font-semibold">{{ loose.length }} people without a reporting manager</h2><ul class="columns-1 text-sm sm:columns-2 lg:columns-3"><OrgNode v-for="r in loose" :key="r.id" :node="r" :kids="kids" :depth="9" :all="false" /></ul></section>
</template>
