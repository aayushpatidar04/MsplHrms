<script setup lang="ts">
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { datetime } from '@/lib/format';
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
defineProps<{ items: any[]; can: any }>();
const item = ref<any>(null);
const form = useForm({ base_url: '', credentials: '', webhook_secret: '', is_enabled: false, sync_cron: '' });
function edit(i: any) { item.value = i; form.clearErrors(); Object.assign(form, { base_url: i.base_url ?? '', credentials: '', webhook_secret: '', is_enabled: i.is_enabled, sync_cron: i.sync_cron ?? '' }); }
</script>

<template>
    <PageHeader title="Connections"><template #sub><p class="text-sm text-muted-foreground">HRMS works fully without these.</p></template></PageHeader>
    <div class="grid gap-4 lg:grid-cols-2"><section v-for="i in items" :key="i.id" class="panel p-4 text-sm"><div class="flex justify-between gap-3"><h2 class="text-base font-semibold">{{ i.name }}</h2><span :class="i.is_enabled ? 'text-good' : 'text-muted-foreground'">{{ i.is_enabled ? 'On' : 'Off' }}</span></div><p class="mt-1 text-muted-foreground">{{ i.adapter.provides.join('. ') }}</p><p v-if="!i.adapter.ready && i.code !== 'biometric'" class="mt-2">Scheduled sync needs: {{ i.adapter.needs }}. The signed webhook already works.</p><p v-if="i.last_error" class="mt-2 text-destructive">{{ i.last_error }}</p><ul v-if="i.logs.length" class="mt-2 divide-y"><li v-for="l in i.logs" :key="l.id" class="flex justify-between py-1"><span>{{ datetime(l.created_at.replace(' ', 'T') + 'Z') }}, {{ l.records }} records</span><StatusBadge :value="l.status" /></li></ul><div v-if="can.edit" class="mt-3 flex gap-2"><Button size="sm" variant="outline" @click="edit(i)">Configure</Button><Button v-if="i.is_enabled" size="sm" variant="outline" @click="router.post(`/admin/integrations/${i.id}/sync`, {}, { preserveScroll: true })">Sync now</Button></div></section></div>
    <Modal :open="!!item" :title="item?.name ?? ''" @update:open="(v) => !v && (item = null)"><form v-if="item" class="space-y-3 text-sm" @submit.prevent="form.put(`/admin/integrations/${item.id}`, { preserveScroll: true, onSuccess: () => (item = null) })"><label class="block">Address<input v-model="form.base_url" type="url" class="field mt-1" placeholder="https://" /></label><label class="block">Credentials<input v-model="form.credentials" type="password" class="field mt-1" autocomplete="off" :placeholder="item.has_credentials ? 'Saved. Leave empty to keep' : ''" /></label><label class="block">Webhook secret, at least 20 characters<input v-model="form.webhook_secret" type="password" class="field mt-1" autocomplete="off" placeholder="Leave empty to keep" /></label><label class="block">Schedule (cron)<input v-model="form.sync_cron" class="field mt-1" placeholder="*/30 * * * *" /></label><label class="flex gap-2"><input v-model="form.is_enabled" type="checkbox" class="size-4 accent-primary" />On</label><p v-for="(e, k) in form.errors" :key="k" class="text-destructive">{{ e }}</p><Button type="submit">Save</Button></form></Modal>
</template>
