<script setup lang="ts">
import StatusBadge from '@/components/StatusBadge.vue';
import { date, datetime, money, month, num, time, words } from '@/lib/format';
import type { Column } from '@/types';
import { Link } from '@inertiajs/vue3';
import { Paperclip } from '@lucide/vue';
defineProps<{ column: Column; value: any; hidden?: boolean; plain?: boolean }>();
</script>

<template>
    <span v-if="hidden" class="text-muted-foreground">Restricted</span>
    <span v-else-if="value === null || value === undefined || value === ''" class="text-muted-foreground" aria-label="Empty">-</span>
    <Link v-else-if="column.type === 'relation' && !plain" :href="`/r/${column.table}/${value.id}`" class="hover:underline" @click.stop>{{ value.label }}</Link>
    <span v-else-if="column.type === 'relation'">{{ value.label }}</span>
    <a v-else-if="column.type === 'file'" :href="value.url" class="link inline-flex items-center gap-1" @click.stop><Paperclip class="size-3.5" />{{ value.name }}</a>
    <span v-else-if="column.type === 'boolean'">{{ value ? 'Yes' : 'No' }}</span>
    <StatusBadge v-else-if="['status', 'stage', 'verification_status', 'payment_status', 'priority', 'geofence_status', 'outcome'].includes(column.name)" :value="value" />
    <span v-else-if="column.type === 'enum'">{{ words(value) }}</span>
    <span v-else-if="column.type === 'date'">{{ date(value) }}</span>
    <span v-else-if="column.type === 'datetime'">{{ datetime(value) }}</span>
    <span v-else-if="column.type === 'time'">{{ time(value) }}</span>
    <span v-else-if="column.type === 'money'">{{ money(value) }}</span>
    <span v-else-if="['decimal', 'decimal4'].includes(column.type)">{{ num(value) }}</span>
    <span v-else-if="/(^|_)month$/.test(column.name) && /^\d{4}-\d{2}$/.test(value)">{{ month(value) }}</span>
    <span v-else-if="column.type === 'json'" class="whitespace-pre-wrap break-words">{{ Array.isArray(value) && value.every((x) => typeof x !== 'object') ? value.join(', ') : JSON.stringify(value, null, 1) }}</span>
    <span v-else class="whitespace-pre-line break-words">{{ value }}</span>
</template>
