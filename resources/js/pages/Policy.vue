<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { date, datetime } from '@/lib/format';
import { router } from '@inertiajs/vue3';
defineProps<{ policy: any; acknowledged: string | null; report: any }>();
</script>

<template>
    <PageHeader :title="policy.title" :crumbs="[{ label: 'Policies', href: '/r/policies' }]"><template #sub><p class="text-sm text-muted-foreground">Version {{ policy.version }}, effective {{ date(policy.effective_from) }}<template v-if="report">. Accepted by {{ report.accepted }} of {{ report.audience }}</template></p></template></PageHeader>
    <article class="panel max-w-3xl whitespace-pre-line p-6 leading-relaxed">{{ policy.content }}</article>
    <p v-if="acknowledged" class="mt-4 text-sm text-good">You accepted this on {{ datetime(acknowledged.replace(' ', 'T') + 'Z') }}.</p><Button v-else class="mt-4" @click="router.post(`/policies/${policy.id}/acknowledge`)">I have read and accept this policy</Button>
</template>
