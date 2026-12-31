<script setup lang="ts">
import { words } from '@/lib/format';
import { AlertTriangle, Check, Circle, Clock, X } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{ value?: string | null }>();
const groups: Record<string, string[]> = {
    good: ['present', 'approved', 'active', 'confirmed', 'completed', 'verified', 'paid', 'published', 'open_vacancy', 'locked', 'final', 'closed', 'resolved', 'accepted', 'joined', 'filled', 'filed', 'available', 'sent', 'success', 'ready', 'inside', 'done'],
    bad: ['absent', 'rejected', 'declined', 'overdue', 'terminated', 'failed', 'missing_punch', 'outside', 'critical', 'damaged', 'lost', 'escalated', 'suspended', 'no_show'],
    wait: ['pending', 'pending_approval', 'processing', 'submitted', 'half_day', 'returned', 'probation', 'notice_period', 'in_progress', 'assigned', 'extended', 'queued', 'running', 'high', 'unpaid', 'late', 'reopened', 'calculated', 'maintenance'],
};
const tone = computed(() => Object.keys(groups).find((k) => groups[k].includes(props.value ?? '')) ?? 'plain');
const icon = computed(() => ({ good: Check, bad: props.value === 'escalated' || props.value === 'overdue' ? AlertTriangle : X, wait: Clock, plain: Circle })[tone.value]);
const style = computed(() => ({ good: 'text-good', bad: 'text-destructive', wait: 'text-warn', plain: 'text-muted-foreground' })[tone.value]);
</script>

<template>
    <span v-if="value" class="inline-flex items-center gap-1.5 whitespace-nowrap font-medium" :class="style"><component :is="icon" class="size-3.5" :stroke-width="2.5" aria-hidden="true" />{{ value === 'not_in' ? 'Not in yet' : value === 'wfh' ? 'Work from home' : words(value) }}</span>
</template>
