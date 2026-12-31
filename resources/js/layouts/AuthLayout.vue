<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
defineProps<{ title: string }>();
</script>

<template>
    <Head :title="title" />
    <div class="grid min-h-dvh lg:grid-cols-[1.1fr_1fr]">
        <div class="hidden flex-col justify-between bg-sidebar p-10 text-sidebar-foreground lg:flex">
            <span class="text-lg font-semibold text-white">MSPL HRMS</span>
            <!-- A load bar like the one on the front of a UPS: the company's own product as the picture. -->
            <svg viewBox="0 0 360 220" class="w-full max-w-lg" aria-hidden="true"><rect v-for="i in 12" :key="i" :x="(i - 1) * 30" :y="200 - i * 15" width="22" :height="i * 15 + 20" rx="2" :fill="i < 10 ? '#f5b335' : '#1c4560'" /></svg>
            <p class="max-w-md text-2xl font-medium leading-snug text-white">Attendance, leave, KPI, pay and approvals for everyone at Mahavir Sys Power.</p>
        </div>
        <main class="flex items-center justify-center p-6"><div class="w-full max-w-sm"><h1 class="mb-6 text-2xl font-semibold tracking-tight">{{ title }}</h1><slot /></div></main>
    </div>
</template>
