<script setup lang="ts">
import type { Page } from '@/types';
import { Link } from '@inertiajs/vue3';
defineProps<{ page: Page<unknown>; only?: string[] }>();
const text = (label: string) => label.replace(/&laquo;|&raquo;/g, '').trim();
</script>

<template>
    <div v-if="page.total" class="flex flex-wrap items-center justify-between gap-3 px-3 py-2 text-sm text-muted-foreground" data-chrome>
        <span>{{ page.from }} to {{ page.to }} of {{ page.total }}</span>
        <nav v-if="page.last_page > 1" class="flex flex-wrap gap-1" aria-label="Pages">
            <template v-for="(l, i) in page.links" :key="i"><Link v-if="l.url" :href="l.url" :only="only" preserve-scroll preserve-state class="rounded px-2.5 py-1 hover:bg-accent" :class="l.active && 'bg-primary text-primary-foreground hover:bg-primary'" :aria-current="l.active ? 'page' : undefined">{{ text(l.label) }}</Link></template>
        </nav>
    </div>
</template>
