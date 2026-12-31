<script setup lang="ts">
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { useForm } from '@inertiajs/vue3';
const props = defineProps<{ token: string; email: string }>();
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
</script>

<template>
    <AuthLayout title="Choose a new password">
        <form class="space-y-4" @submit.prevent="form.post('/reset-password')">
            <div><label for="p1" class="mb-1 block text-sm font-medium">New password</label><input id="p1" v-model="form.password" type="password" class="field h-10" autocomplete="new-password" required /><p class="mt-1 text-sm text-muted-foreground">At least 10 characters, with letters and numbers.</p><p v-if="form.errors.password || form.errors.email" class="mt-1 text-sm text-destructive" role="alert">{{ form.errors.password ?? form.errors.email }}</p></div>
            <div><label for="p2" class="mb-1 block text-sm font-medium">Repeat it</label><input id="p2" v-model="form.password_confirmation" type="password" class="field h-10" autocomplete="new-password" required /></div>
            <Button type="submit" size="lg" class="w-full" :disabled="form.processing">Save password</Button>
        </form>
    </AuthLayout>
</template>
