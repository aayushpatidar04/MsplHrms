<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { ref, watch } from 'vue';
const props = defineProps<{ node: any; kids: Map<number, any[]>; depth: number; all: boolean }>();
const open = ref(props.depth < 2);
watch(() => props.all, (v) => (open.value = v));
</script>

<template>
    <li><div class="flex items-center gap-1 py-1"><button v-if="kids.get(node.id)?.length" class="rounded p-0.5 hover:bg-accent" :aria-expanded="open" :aria-label="`${open ? 'Hide' : 'Show'} the team of ${node.name}`" @click="open = !open"><ChevronRight class="size-4 transition-transform" :class="open && 'rotate-90'" /></button><span v-else class="w-5" /><Link :href="`/r/employees/${node.id}`" class="font-medium hover:underline">{{ node.name }}</Link><span class="truncate text-sm text-muted-foreground">{{ [node.title, node.department, node.branch].filter(Boolean).join(', ') }}<template v-if="kids.get(node.id)?.length">. {{ kids.get(node.id)!.length }} direct</template></span></div>
        <ul v-if="open && kids.get(node.id)?.length" class="ml-2.5 border-l pl-4"><OrgNode v-for="k in kids.get(node.id)" :key="k.id" :node="k" :kids="kids" :depth="depth + 1" :all="all" /></ul></li>
</template>
