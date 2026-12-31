<script setup lang="ts">
import Chart from '@/components/Chart.vue';
import PageHeader from '@/components/PageHeader.vue';
import PunchCard from '@/components/PunchCard.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { useApp } from '@/composables/useApp';
import { useLive } from '@/composables/useRealtime';
import { date, month, num, short } from '@/lib/format';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{ dash: any }>();
const { auth } = useApp();
useLive(['attendance', 'leave', 'approvals', 'kpi', 'tasks', 'field', 'workflow'], ['dash']);
const d = computed(() => props.dash);
const me = computed(() => d.value.me);
const title = computed(() => ({ management: 'Company today', hr: 'HR today', finance: 'Finance today', department: 'Department today', manager: 'Team today', employee: `Hello, ${(me.value.employee?.name ?? auth.value.name).split(' ')[0]}` })[d.value.level as string]);
const card = (key: string) => d.value.cards?.find((c: any) => c.key === key);
/** One bar for the whole workforce: it always adds up to the headcount. */
const rail = computed(() => {
    const total = Number(card('strength')?.value ?? 0);
    return total ? [['present', 'Present', 'bg-chart-1'], ['field', 'Field or home', 'bg-chart-4'], ['on_leave', 'On leave', 'bg-chart-3'], ['absent', 'Not in yet', 'bg-input']].map(([k, label, color]) => ({ label, color, value: Number(card(k)?.value ?? 0), link: card(k)?.link, share: (Number(card(k)?.value ?? 0) / total) * 100 })) : [];
});
</script>

<template>
    <PageHeader :title="title ?? 'Dashboard'"><template #sub><p v-if="me.employee" class="text-sm text-muted-foreground">{{ me.employee.designation ?? me.employee.code }}, {{ me.employee.branch }}</p></template></PageHeader>

    <section v-if="d.cards" class="panel mb-4 p-4" aria-label="Attendance now">
        <div class="flex flex-wrap items-baseline justify-between gap-x-8 gap-y-1"><p><Link :href="card('strength').link" class="text-3xl font-semibold tracking-tight hover:underline">{{ card('strength').value }}</Link> <span class="text-muted-foreground">people on roll</span></p><Link :href="card('late').link" class="text-sm hover:underline"><b class="font-semibold">{{ card('late').value }}</b> arrived late today</Link></div>
        <div class="mt-3 flex h-7 gap-0.5 overflow-hidden rounded" role="img" :aria-label="rail.map((r) => `${r.label} ${r.value}`).join(', ')"><div v-for="r in rail.filter((r) => r.value)" :key="r.label" :class="r.color" :style="{ width: `${r.share}%` }" :title="`${r.label}: ${r.value}`" /></div>
        <ul class="mt-3 grid grid-cols-2 gap-x-6 gap-y-2 sm:grid-cols-4"><li v-for="r in rail" :key="r.label"><Link :href="r.link" class="group flex items-baseline gap-2"><span class="size-2.5 shrink-0 rounded-sm" :class="r.color" /><span class="text-xl font-semibold">{{ r.value }}</span><span class="text-sm text-muted-foreground group-hover:underline">{{ r.label }}</span></Link></li></ul>
    </section>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4" :class="d.level === 'employee' ? 'lg:col-span-3' : 'lg:col-span-2'">
            <PunchCard v-if="me.employee && d.level === 'employee'" :me="me" />
            <div v-if="d.cards" class="grid gap-4 md:grid-cols-2">
                <section class="panel p-4"><Chart v-if="d.attendance_trend.length" title="Attendance, last 14 days" kind="stack" :labels="d.attendance_trend.map((r: any) => date(r.work_date).slice(0, 5))" :series="[{ name: 'Present', values: d.attendance_trend.map((r: any) => r.present) }, { name: 'Absent', values: d.attendance_trend.map((r: any) => r.absent) }, { name: 'On leave', values: d.attendance_trend.map((r: any) => r.on_leave) }]" /><p v-else class="text-sm text-muted-foreground">Attendance appears here after the first day of use.</p></section>
                <section class="panel p-4"><Chart v-if="d.kpi_trend.length" title="Average KPI rating by month" :labels="d.kpi_trend.map((r: any) => month(r.month))" :series="[{ name: 'Rating out of 5', values: d.kpi_trend.map((r: any) => r.rating) }]" :max="5" /><p v-else class="text-sm text-muted-foreground">KPI ratings appear once sheets are scored.</p></section>
                <section v-if="d.kpi_departments.length" class="panel p-4 md:col-span-2"><Chart :title="`KPI rating by department, ${month(d.kpi_month)}`" kind="rows" :labels="d.kpi_departments.map((r: any) => r.name)" :series="[{ name: 'Rating', values: d.kpi_departments.map((r: any) => r.rating) }]" :max="5" :format="(v) => v.toFixed(2)" :height="Math.max(90, d.kpi_departments.length * 34)" /></section>
                <section v-if="d.branches?.length" class="panel p-4"><Chart title="People by branch" kind="rows" :labels="d.branches.map((r: any) => r.name)" :series="[{ name: 'People', values: d.branches.map((r: any) => r.value) }]" :height="Math.max(90, d.branches.length * 34)" /></section>
                <section v-if="d.departments?.length" class="panel p-4"><Chart title="People by department" kind="rows" :labels="d.departments.map((r: any) => r.name)" :series="[{ name: 'People', values: d.departments.map((r: any) => r.value) }]" :height="Math.max(90, d.departments.length * 34)" /></section>
                <section v-if="d.payroll_trend?.length" class="panel p-4 md:col-span-2"><Chart title="Monthly cost to company" kind="bar" :labels="d.payroll_trend.map((r: any) => month(r.month))" :series="[{ name: 'Cost', values: d.payroll_trend.map((r: any) => r.cost) }]" :format="short" /></section>
            </div>
            <section v-if="d.team?.length" class="panel overflow-x-auto"><h2 class="px-4 pb-2 pt-4 text-sm font-semibold">Team</h2><table class="tbl"><thead><tr><th>Name</th><th>Designation</th><th>Today</th><th class="num">KPI rating, {{ month(d.kpi_month) }}</th></tr></thead><tbody><tr v-for="t in d.team" :key="t.id"><td><Link :href="`/r/employees/${t.id}`" class="hover:underline">{{ t.name }}</Link></td><td>{{ t.designation ?? '-' }}</td><td><StatusBadge :value="t.status" /></td><td class="num">{{ t.rating ?? '-' }}</td></tr></tbody></table></section>
        </div>

        <div :class="d.level === 'employee' ? 'gap-4 space-y-4 md:columns-2 lg:col-span-3 xl:columns-3 [&>*]:break-inside-avoid' : 'space-y-4'">
            <section v-if="me.approvals || d.todo?.length" class="panel p-4"><h2 class="mb-2 text-sm font-semibold">Waiting for you</h2><ul class="divide-y text-sm"><li v-if="me.approvals"><Link href="/approvals" class="flex justify-between py-2 hover:underline"><span>Approvals</span><b>{{ me.approvals }}</b></Link></li><li v-for="t in d.todo" :key="t.label"><Link :href="t.link" class="flex justify-between py-2 hover:underline"><span>{{ t.label }}</span><b>{{ t.count }}</b></Link></li></ul></section>
            <section v-if="d.facts" class="panel p-4"><h2 class="mb-2 text-sm font-semibold">Position</h2><dl class="divide-y text-sm"><div v-for="f in d.facts.filter((x: any) => x.value !== null)" :key="f.label" class="flex justify-between gap-3 py-2"><dt class="text-muted-foreground">{{ f.label }}</dt><dd class="font-semibold">{{ f.money ? short(f.value) : f.value }}</dd></div></dl></section>
            <PunchCard v-if="me.employee && d.level !== 'employee'" :me="me" compact />
            <section v-if="me.employee" class="panel p-4"><div class="mb-2 flex justify-between"><h2 class="text-sm font-semibold">My KPI</h2><Link href="/kpi" class="link text-sm">Open</Link></div>
                <template v-if="me.kpi"><p class="flex items-baseline gap-2"><span class="text-3xl font-semibold">{{ num(me.kpi.rating) }}</span><span class="text-sm text-muted-foreground">of 5, {{ month(me.kpi.month) }}</span></p><p class="mt-1 text-sm text-muted-foreground">Score {{ num(me.kpi.total_score) }} of 100<template v-if="me.kpi.pending">, {{ me.kpi.pending }} entries awaiting approval</template></p><Link v-if="me.kpi.declined" :href="`/kpi?month=${me.kpi.month}`" class="mt-2 block text-sm font-medium text-destructive hover:underline">{{ me.kpi.declined }} declined. See why</Link></template>
                <p v-else class="text-sm text-muted-foreground">No KPI has been assigned to you yet.</p></section>
            <section v-if="me.employee" class="panel p-4"><div class="mb-2 flex justify-between"><h2 class="text-sm font-semibold">Leave balance</h2><Link href="/r/leave_requests/create" class="link text-sm">Apply for leave</Link></div><dl class="divide-y text-sm"><div v-for="l in me.leave" :key="l.code" class="flex justify-between py-1.5"><dt>{{ l.name }}</dt><dd><b>{{ num(l.balance) }}</b><span v-if="Number(l.pending)" class="text-muted-foreground"> ({{ num(l.pending) }} pending)</span></dd></div><p v-if="!me.leave.length" class="text-muted-foreground">Balances appear after the first monthly credit.</p></dl></section>
            <section v-if="me.tasks?.length" class="panel p-4"><h2 class="mb-2 text-sm font-semibold">My tasks</h2><ul class="divide-y text-sm"><li v-for="t in me.tasks" :key="t.id"><Link :href="`/r/tasks/${t.id}`" class="flex justify-between gap-3 py-2 hover:underline"><span>{{ t.title }}</span><span class="shrink-0 text-muted-foreground">{{ date(t.due_date) }}</span></Link></li></ul></section>
            <section v-if="me.requests?.length" class="panel p-4"><h2 class="mb-2 text-sm font-semibold">My requests</h2><ul class="divide-y text-sm"><li v-for="r in me.requests" :key="r.id" class="flex justify-between gap-3 py-2"><Link :href="`/r/${r.subject_type}/${r.subject_id}`" class="hover:underline">{{ r.title }}</Link><StatusBadge :value="r.status" /></li></ul></section>
            <section v-if="me.announcements?.length" class="panel p-4"><h2 class="mb-2 text-sm font-semibold">Announcements</h2><ul class="divide-y text-sm"><li v-for="a in me.announcements" :key="a.id"><Link :href="`/r/announcements/${a.id}`" class="flex justify-between gap-3 py-2 hover:underline"><span :class="a.is_pinned && 'font-medium'">{{ a.title }}</span><span class="shrink-0 text-muted-foreground">{{ date(a.publish_at.replace(' ', 'T') + 'Z') }}</span></Link></li></ul></section>
        </div>
    </div>
</template>
