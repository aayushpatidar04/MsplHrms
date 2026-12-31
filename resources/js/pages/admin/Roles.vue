<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { words } from '@/lib/format';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
const props = defineProps<{ roles: any[]; modules: Record<string, string>; actions: string[]; fields: string[]; can: any }>();
const id = ref(props.roles[0]?.id);
const role = computed(() => props.roles.find((r) => r.id === id.value));
const form = useForm<{ permissions: string[] }>({ permissions: [] });
watch(role, (r) => (form.permissions = [...(r?.permissions ?? [])]), { immediate: true });
const locked = computed(() => !props.can.edit || role.value?.name === 'system_admin');
const row = (m: string) => { const all = props.actions.map((a) => `${m}.${a}`); const on = all.every((p) => form.permissions.includes(p)); form.permissions = on ? form.permissions.filter((p) => !all.includes(p)) : [...new Set([...form.permissions, ...all])]; };
function add() { const name = prompt('Name for the new role, for example branch_accountant'); if (name) router.post('/admin/roles', { name: name.trim().toLowerCase().replace(/\s+/g, '_'), permissions: [] }); }
</script>

<template>
    <PageHeader title="Roles"><Button v-if="can.edit" variant="outline" @click="add">New role</Button><Button v-if="!locked" :disabled="form.processing || !form.isDirty" @click="form.post(`/admin/roles/${id}`, { preserveScroll: true })">Save role</Button></PageHeader>
    <div class="mb-3 flex flex-wrap gap-2"><button v-for="r in roles" :key="r.id" class="rounded border bg-card px-3 py-1.5 text-sm" :class="id === r.id && 'border-primary bg-accent font-medium'" :aria-pressed="id === r.id" @click="id = r.id">{{ r.label }} <span class="text-muted-foreground">{{ r.users }}</span></button></div>
    <div class="panel overflow-x-auto"><table class="tbl"><thead><tr><th class="sticky left-0 z-10">Module</th><th v-for="a in actions" :key="a" class="text-center">{{ words(a) }}</th></tr></thead><tbody><tr v-for="(l, m) in modules" :key="m"><td class="sticky left-0 z-10 bg-card"><button v-if="!locked" class="hover:underline" :title="`Turn everything on or off for ${l}`" @click="row(String(m))">{{ l }}</button><template v-else>{{ l }}</template></td><td v-for="a in actions" :key="a" class="text-center"><input v-model="form.permissions" type="checkbox" :value="`${m}.${a}`" :disabled="locked" class="size-4 accent-primary" :aria-label="`${l}: ${words(a)}`" /></td></tr></tbody></table></div>
    <section class="panel mt-4 p-4 text-sm"><h2 class="mb-2 font-semibold">Confidential information</h2><div class="flex flex-wrap gap-x-6 gap-y-2"><label v-for="f in fields" :key="f" class="flex gap-2"><input v-model="form.permissions" type="checkbox" :value="f" :disabled="locked" class="size-4 accent-primary" />{{ words(f.replace('field.', '')) }}</label></div></section>
</template>
