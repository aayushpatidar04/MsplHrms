<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
defineProps<{ title: string; description?: string; wide?: boolean }>();
const open = defineModel<boolean>('open', { required: true });
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent :class="wide ? 'sm:max-w-3xl' : 'sm:max-w-lg'" class="max-h-[90vh] overflow-y-auto">
            <DialogHeader><DialogTitle>{{ title }}</DialogTitle><DialogDescription :class="!description && 'sr-only'">{{ description ?? title }}</DialogDescription></DialogHeader>
            <slot />
        </DialogContent>
    </Dialog>
</template>
