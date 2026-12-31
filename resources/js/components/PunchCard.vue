<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { hours, time } from '@/lib/format';
import { router } from '@inertiajs/vue3';
import { LogIn, LogOut } from '@lucide/vue';
import { computed, ref } from 'vue';

const props = defineProps<{ me: any; compact?: boolean }>();
const busy = ref(false);
const note = ref('');
const inside = computed(() => props.me.last_punch && ['in', 'break_in', 'break_out'].includes(props.me.last_punch.punch_type));
function uuid() {
    // randomUUID needs HTTPS; this keeps local test installations working.
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 15) | 64;
    b[8] = (b[8] & 63) | 128;
    return [...b].map((x, i) => ([4, 6, 8, 10].includes(i) ? '-' : '') + x.toString(16).padStart(2, '0')).join('');
}
const position = () => new Promise<GeolocationPosition | null>((done) => (navigator.geolocation ? navigator.geolocation.getCurrentPosition(done, () => done(null), { timeout: 8000, enableHighAccuracy: true }) : done(null)));
const counts: [string, string][] = [['present', 'Present'], ['half_day', 'Half days'], ['leave', 'Leave'], ['absent', 'Absent'], ['late', 'Late']];

/** Location is read only at the moment of the punch. */
async function punch(type: string, source = 'web') {
    busy.value = true;
    note.value = 'Checking your location';
    const p = await position();
    note.value = p ? '' : 'Location was not available; the punch is sent without it.';
    router.post('/attendance/punch', { uuid: uuid(), type, source, latitude: p?.coords.latitude, longitude: p?.coords.longitude, accuracy: p?.coords.accuracy }, { preserveScroll: true, onFinish: () => (busy.value = false) });
}
</script>

<template>
    <section class="panel p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-sm font-semibold">My attendance today</h2>
                <p class="mt-1 text-sm text-muted-foreground"><template v-if="me.today?.first_in">In at {{ time(me.today.first_in) }}<template v-if="me.today.last_out">, out at {{ time(me.today.last_out) }}, worked {{ hours(me.today.worked_minutes) }}</template><template v-if="me.today.late_minutes">, {{ me.today.late_minutes }} min late</template></template><template v-else>Not checked in yet</template></p>
            </div>
            <div class="flex gap-2">
                <Button v-if="!inside" :disabled="busy" @click="punch('in')"><LogIn />Check in</Button>
                <Button v-if="!inside && !compact" variant="outline" :disabled="busy" @click="punch('in', 'wfh')">Work from home</Button>
                <Button v-if="inside" :disabled="busy" @click="punch('out')"><LogOut />Check out</Button>
            </div>
        </div>
        <p v-if="note" class="mt-2 text-sm text-muted-foreground" role="status">{{ note }}</p>
        <dl v-if="!compact" class="mt-4 grid grid-cols-5 gap-2 border-t pt-3 text-center"><div v-for="[k, l] in counts" :key="k" class="flex flex-col-reverse"><dt class="text-xs text-muted-foreground">{{ l }}</dt><dd class="text-xl font-semibold">{{ me.month[k] }}</dd></div></dl>
    </section>
</template>
