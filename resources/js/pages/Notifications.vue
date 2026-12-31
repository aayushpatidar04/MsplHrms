<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import Pager from '@/components/Pager.vue';
import { Button } from '@/components/ui/button';
import { useLive } from '@/composables/useRealtime';
import { datetime } from '@/lib/format';
import { router } from '@inertiajs/vue3';
defineProps<{ items: any }>();
useLive([''], ['items']);
const open = (n: any) => router.post(`/notifications/read/${n.id}`, {}, { preserveScroll: true, onSuccess: () => n.deep_link && router.visit(n.deep_link) });
</script>

<template>
    <PageHeader title="Notifications"><Button variant="outline" @click="router.post('/notifications/read', {}, { preserveScroll: true })">Mark all as read</Button></PageHeader>
    <div class="panel divide-y"><button v-for="n in items.data" :key="n.id" class="flex w-full items-start gap-3 p-4 text-left hover:bg-accent/60" @click="open(n)"><span class="mt-1.5 size-2 shrink-0 rounded-full" :class="n.read_at ? 'bg-transparent' : n.priority === 'critical' ? 'bg-destructive' : 'bg-primary'"><span v-if="!n.read_at" class="sr-only">Unread</span></span><span class="flex-1"><span :class="!n.read_at && 'font-semibold'">{{ n.title }}</span><span class="block text-sm text-muted-foreground">{{ n.body }}</span></span><span class="shrink-0 text-sm text-muted-foreground">{{ datetime(n.created_at) }}</span></button><p v-if="!items.data.length" class="p-8 text-sm text-muted-foreground">Nothing new.</p><Pager :page="items" /></div>
</template>
