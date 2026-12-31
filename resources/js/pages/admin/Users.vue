<script setup lang="ts">
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pager from '@/components/Pager.vue';
import { Button } from '@/components/ui/button';
import { useApp } from '@/composables/useApp';
import { datetime, words } from '@/lib/format';
import { router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
const props = defineProps<{ users: any; roles: { name: string; label: string }[]; can: any; scopeUnits: Record<string, { id: number; name: string }[]> }>();
const { auth } = useApp();
const q = ref('');
let t: ReturnType<typeof setTimeout>;
watch(q, (v) => { clearTimeout(t); t = setTimeout(() => router.get('/admin/users', { q: v }, { preserveState: true, only: ['users'], replace: true }), 300); });
const user = ref<any>(null);
const form = useForm<{ is_active: boolean; roles: string[]; scopes: { type: string; id: number | null }[] }>({ is_active: true, roles: [], scopes: [] });
function edit(u: any) { user.value = u; form.clearErrors(); form.is_active = u.is_active; form.roles = [...u.roles]; form.scopes = u.scopes.map((s: any) => ({ ...s })); }
const label = (r: string) => props.roles.find((x) => x.name === r)?.label ?? r;
const types: Record<string, string> = { company_all: 'Every company', company: 'One company', branch: 'Branch', department: 'Department', job_function: 'Function', direct_reports: 'Direct reports', indirect_reports: 'All reports', employee: 'One employee (id)' };
const scope = (s: any) => (props.scopeUnits[s.type] ? `${types[s.type]}: ${props.scopeUnits[s.type].find((x) => x.id === s.id)?.name}` : types[s.type] ?? words(s.type));
</script>

<template>
    <PageHeader title="Users and access"><input v-model="q" type="search" class="field w-56" placeholder="Name or e-mail" aria-label="Find a user" /></PageHeader>
    <div class="panel overflow-x-auto"><table class="tbl"><thead><tr><th>User</th><th>Roles</th><th>Sees</th><th>Two-step sign-in</th><th>Last sign-in</th><th></th></tr></thead><tbody><tr v-for="u in users.data" :key="u.id" :class="!u.is_active && 'text-muted-foreground'"><td><b class="font-medium">{{ u.name }}</b><template v-if="!u.is_active"> (disabled)</template><span class="block text-muted-foreground">{{ u.email }}</span></td><td>{{ u.roles.map(label).join(', ') }}</td><td>{{ u.scopes.map(scope).join('; ') || 'Own record and own team' }}</td><td>{{ u.two_factor ? 'On' : 'Off' }}</td><td>{{ datetime(u.last_login_at) || 'Never' }}</td><td class="num"><Button v-if="can.edit && u.id !== auth.id" size="sm" variant="outline" @click="edit(u)">Change</Button></td></tr></tbody></table><Pager :page="users" /></div>
    <Modal :open="!!user" :title="`Access for ${user?.name}`" wide @update:open="(v) => !v && (user = null)">
        <form v-if="user" class="space-y-5 text-sm" @submit.prevent="form.put(`/admin/users/${user.id}`, { preserveScroll: true, onSuccess: () => (user = null) })">
            <label class="flex gap-2"><input v-model="form.is_active" type="checkbox" class="size-4 accent-primary" />Can sign in</label>
            <fieldset><legend class="mb-2 font-medium">Roles: what they may do</legend><div class="grid gap-1.5 sm:grid-cols-2"><label v-for="r in roles" :key="r.name" class="flex gap-2"><input v-model="form.roles" type="checkbox" :value="r.name" class="size-4 accent-primary" />{{ r.label }}</label></div></fieldset>
            <fieldset><legend class="mb-1 font-medium">Reach: whose records they see</legend><p class="mb-2 text-muted-foreground">Everyone sees their own record, and managers see their team. Branch and department together mean that department in that branch.</p><div v-for="(s, i) in form.scopes" :key="i" class="mb-2 flex gap-2"><select v-model="s.type" class="field" aria-label="Type" @change="s.id = null"><option v-for="(l, k) in types" :key="k" :value="k">{{ l }}</option></select><select v-if="scopeUnits[s.type]" v-model="s.id" class="field" aria-label="Unit" required><option v-for="u in scopeUnits[s.type]" :key="u.id" :value="u.id">{{ u.name }}</option></select><input v-else-if="s.type === 'employee'" v-model.number="s.id" class="field" type="number" aria-label="Employee id" required /><Button type="button" variant="ghost" @click="form.scopes.splice(i, 1)">Remove</Button></div><Button type="button" size="sm" variant="outline" @click="form.scopes.push({ type: 'branch', id: null })">Add reach</Button></fieldset>
            <div class="flex gap-2"><Button type="submit" :disabled="form.processing">Save access</Button><Button v-if="user.two_factor && auth.roles.includes('system_admin')" type="button" variant="outline" @click="router.post(`/admin/users/${user.id}/reset-two-factor`)">Reset two-step sign-in</Button></div>
        </form>
    </Modal>
</template>
