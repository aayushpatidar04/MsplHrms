<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
defineProps<{ title: string; crumbs?: { label: string; href: string }[] }>();
</script>

<template>
    <Head :title="title" />
    <header class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <nav v-if="crumbs?.length" aria-label="Breadcrumb" class="mb-1 flex flex-wrap items-center gap-1 text-sm text-muted-foreground" data-chrome>
                <template v-for="c in crumbs" :key="c.href"><Link :href="c.href" class="hover:text-foreground hover:underline">{{ c.label }}</Link><ChevronRight class="size-3.5" aria-hidden="true" /></template>
            </nav>
            <h1 class="text-xl font-semibold tracking-tight text-balance">{{ title }}</h1>
            <slot name="sub" />
        </div>
        <div class="flex flex-wrap items-center gap-2" data-chrome><slot /></div>
    </header>
</template>
