<script setup lang="ts">
import MonthPicker from '@/components/MonthPicker.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useLive } from '@/composables/useRealtime';
import { date, hours, time, words } from '@/lib/format';
import { Link, router } from '@inertiajs/vue3';
defineProps<{ month: string; days: any[]; punches: any[]; holidays: any[]; shift: any }>();
useLive(['attendance'], ['days', 'punches']);
const day = (d: string) => new Date(`${d}T00:00:00Z`).toLocaleDateString('en-GB', { weekday: 'short', timeZone: 'UTC' });
</script>

<template>
    <PageHeader title="My attendance"><template #sub><p class="text-sm text-muted-foreground">{{ shift.name }} shift, {{ time(shift.start_time) }} to {{ time(shift.end_time) }}, {{ shift.grace_in_minutes }} minutes grace</p></template><MonthPicker :model-value="month" @update:model-value="(m) => router.get('/attendance', { month: m }, { preserveState: true })" /><Button as-child variant="outline"><Link href="/r/outdoor_duties/create">Outdoor duty or WFH</Link></Button></PageHeader>
    <section v-if="punches.length" class="panel mb-4 p-4"><h2 class="mb-2 text-sm font-semibold">Latest punches</h2><ul class="flex flex-wrap gap-x-6 gap-y-2 text-sm"><li v-for="p in punches" :key="p.id"><b>{{ words(p.punch_type) }}</b> {{ time(p.punched_at) }}<span class="text-muted-foreground">, {{ words(p.source) }}<template v-if="p.matched_site">, {{ p.matched_site }}</template><template v-else-if="p.geofence_status === 'outside'">, outside approved locations</template><template v-if="p.verification_status === 'pending'">, waiting for verification</template></span></li></ul></section>
    <div class="panel overflow-x-auto"><table class="tbl"><thead><tr><th>Date</th><th>Status</th><th>In</th><th>Out</th><th>Worked</th><th>Late</th><th>Overtime</th><th><span class="sr-only">Correct</span></th></tr></thead><tbody><tr v-for="d in days" :key="d.id"><td>{{ date(d.work_date) }} <span class="text-muted-foreground">{{ day(d.work_date) }}</span></td><td><StatusBadge :value="d.status" /><span v-if="d.is_regularized" class="text-xs text-muted-foreground"> corrected</span></td><td>{{ time(d.first_in) }}</td><td>{{ time(d.last_out) }}</td><td>{{ hours(d.worked_minutes) }}</td><td>{{ d.late_minutes ? `${d.late_minutes} min` : '' }}</td><td>{{ hours(d.overtime_minutes) }}</td><td class="num"><Link v-if="!d.is_locked && ['absent', 'missing_punch', 'half_day'].includes(d.status)" :href="`/r/attendance_regularizations/create?work_date=${d.work_date}`" class="link">Correct</Link></td></tr></tbody></table><p v-if="!days.length" class="p-8 text-sm text-muted-foreground">No attendance for this month.</p></div>
    <p v-if="holidays.length" class="mt-3 text-sm text-muted-foreground">Holidays: {{ holidays.map((h) => `${h.name} (${date(h.holiday_date)})`).join(', ') }}</p>
</template>
