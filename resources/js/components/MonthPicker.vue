<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { month, shiftMonth } from '@/lib/format';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
const props = defineProps<{ modelValue: string }>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const go = (by: number) => emit('update:modelValue', shiftMonth(props.modelValue, by));
</script>

<template>
    <div class="flex items-center gap-1">
        <Button variant="outline" size="icon" aria-label="Previous month" @click="go(-1)"><ChevronLeft /></Button>
        <label class="relative"><span class="sr-only">Month: {{ month(modelValue) }}</span><input type="month" class="field w-40" :value="modelValue" @change="emit('update:modelValue', ($event.target as HTMLInputElement).value)" /></label>
        <Button variant="outline" size="icon" aria-label="Next month" @click="go(1)"><ChevronRight /></Button>
    </div>
</template>
