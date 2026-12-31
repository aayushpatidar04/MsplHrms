<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Link } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
defineProps<{ steps: any[] }>();
</script>

<template>
    <PageHeader title="Set-up guide"><template #sub><p class="text-sm text-muted-foreground">{{ steps.filter((s) => s.done).length }} of {{ steps.length }} done</p></template></PageHeader>
    <ol class="panel max-w-3xl divide-y"><li v-for="(s, i) in steps" :key="s.title" class="flex items-start gap-4 p-4"><span class="grid size-7 shrink-0 place-items-center rounded-full border text-sm" :class="s.done && 'border-good bg-good text-background'"><Check v-if="s.done" class="size-4" aria-label="Done" /><template v-else>{{ i + 1 }}</template></span><div class="flex-1"><h2 class="font-medium">{{ s.title }}</h2><p class="text-sm text-muted-foreground">{{ s.text }}</p></div><Link :href="s.link" class="link text-sm">Open</Link></li></ol>
</template>
