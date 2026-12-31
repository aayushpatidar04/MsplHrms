<script setup lang="ts">
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { useForm } from '@inertiajs/vue3';
const form = useForm({ code: '' });
</script>

<template>
    <AuthLayout title="Enter your code">
        <form class="space-y-4" @submit.prevent="form.post('/two-factor', { onError: () => form.reset() })">
            <div><label for="code" class="mb-1 block text-sm font-medium">6-digit code from your authenticator app</label><input id="code" v-model="form.code" class="field h-12 text-center text-2xl tracking-[0.4em]" inputmode="numeric" maxlength="6" autocomplete="one-time-code" autofocus required /><p v-if="form.errors.code" class="mt-1 text-sm text-destructive" role="alert">{{ form.errors.code }}</p></div>
            <Button type="submit" size="lg" class="w-full" :disabled="form.processing || form.code.length < 6">Continue</Button>
        </form>
        <p class="mt-5 text-sm text-muted-foreground">Lost your phone? A System Administrator can reset two-step sign-in for you.</p>
    </AuthLayout>
</template>
