<script setup lang="ts">
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
const form = useForm({ email: '' });
const page = usePage<any>();
</script>

<template>
    <AuthLayout title="Reset your password">
        <p v-if="page.props.flash?.success" class="mb-4 text-sm text-good" role="status">{{ page.props.flash.success }}</p>
        <form class="space-y-4" @submit.prevent="form.post('/forgot-password')"><div><label for="email" class="mb-1 block text-sm font-medium">Work e-mail</label><input id="email" v-model="form.email" type="email" class="field h-10" required autofocus /><p v-if="form.errors.email" class="mt-1 text-sm text-destructive">{{ form.errors.email }}</p></div><Button type="submit" size="lg" class="w-full" :disabled="form.processing">Send reset link</Button></form>
        <p class="mt-5 text-sm"><Link href="/login" class="link">Back to sign in</Link></p>
    </AuthLayout>
</template>
