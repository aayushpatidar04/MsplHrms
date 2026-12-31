<script setup lang="ts">
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
const form = useForm({ email: '', password: '', remember: false });
const show = ref(false);
const flash = usePage<any>().props.flash;
</script>

<template>
    <AuthLayout title="Sign in">
        <p v-if="flash?.success" class="mb-4 text-sm text-good" role="status">{{ flash.success }}</p>
        <form class="space-y-4" @submit.prevent="form.post('/login', { onFinish: () => form.reset('password') })">
            <div><label for="email" class="mb-1 block text-sm font-medium">Work e-mail</label><input id="email" v-model="form.email" type="email" class="field h-10" autocomplete="username" required autofocus /><p v-if="form.errors.email" class="mt-1 text-sm text-destructive" role="alert">{{ form.errors.email }}</p></div>
            <div><div class="mb-1 flex justify-between text-sm"><label for="password" class="font-medium">Password</label><button type="button" class="link" @click="show = !show">{{ show ? 'Hide' : 'Show' }}</button></div><input id="password" v-model="form.password" :type="show ? 'text' : 'password'" class="field h-10" autocomplete="current-password" required /></div>
            <label class="flex items-center gap-2 text-sm"><input v-model="form.remember" type="checkbox" class="size-4 accent-primary" />Keep me signed in on this computer</label>
            <Button type="submit" size="lg" class="w-full" :disabled="form.processing">Sign in</Button>
        </form>
        <p class="mt-5 text-sm text-muted-foreground">Your KPI software e-mail and password work here. <Link href="/forgot-password" class="link">Reset your password</Link></p>
    </AuthLayout>
</template>
