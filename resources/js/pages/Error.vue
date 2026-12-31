<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
const props = defineProps<{ status: number; message?: string | null; requestId: string }>();
const text = computed(() => ({ 403: ['You do not have access to this', 'Ask your manager or HR if you need it for your work.'], 404: ['Not found', 'It may have been removed, or it is outside your access.'], 503: ['Down for maintenance', 'Please try again in a few minutes.'] })[props.status] ?? ['Something went wrong', `Try again. If it keeps happening, send IT this reference: ${props.requestId}`]);
</script>

<template>
    <Head :title="text[0]" />
    <main class="grid min-h-dvh place-items-center p-6"><div class="max-w-md"><h1 class="text-2xl font-semibold">{{ text[0] }}</h1><p class="mt-2 text-muted-foreground">{{ message || text[1] }}</p><Link href="/" class="link mt-5 inline-block">Go to the dashboard</Link></div></main>
</template>
