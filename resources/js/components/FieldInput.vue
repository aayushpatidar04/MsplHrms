<script setup lang="ts">
import RelationSelect from '@/components/RelationSelect.vue';
import { words } from '@/lib/format';
import type { Column } from '@/types';
import { computed, ref } from 'vue';

const props = defineProps<{ field: Column; error?: string; current?: any }>();
const model = defineModel<any>();
const id = `f-${props.field.name}`;
const wide = computed(() => ['text', 'longtext', 'json'].includes(props.field.type));
const inputType = computed(() => ({ date: 'date', datetime: 'datetime-local', time: 'time', integer: 'number' })[props.field.type] ?? (/(^|_)month$/.test(props.field.name) ? 'month' : /email/.test(props.field.name) ? 'email' : 'text'));
const mode = computed(() => (['money', 'decimal', 'decimal4', 'coordinate'].includes(props.field.type) ? 'decimal' : undefined));
const jsonError = ref('');
const isDays = computed(() => props.field.name === 'weekly_offs');
const isUnits = computed(() => ['branch_ids', 'department_ids'].includes(props.field.name));
const jsonText = ref(model.value ? JSON.stringify(model.value, null, 2) : '');
function parse(text: string) {
    jsonText.value = text;
    try {
        model.value = text.trim() ? JSON.parse(text) : null;
        jsonError.value = '';
    } catch {
        jsonError.value = 'This is not valid JSON yet.';
    }
}
const list = computed({ get: () => (model.value ?? []).join(', '), set: (v: string) => (model.value = v.split(/[\s,]+/).filter(Boolean).map((x) => (isUnits.value ? Number(x) : x))) });
</script>

<template>
    <div :class="wide && 'sm:col-span-2'">
        <label v-if="field.type === 'boolean'" class="flex h-full items-end gap-2 pb-2 text-sm"><input :id="id" v-model="model" type="checkbox" class="size-4 accent-primary" :true-value="true" :false-value="false" />{{ field.label }}</label>
        <template v-else>
            <label :for="id" class="mb-1 block text-sm font-medium">{{ field.label }}<span v-if="field.required && field.default === undefined" class="text-destructive" aria-hidden="true"> *</span></label>
            <RelationSelect v-if="field.type === 'relation'" :id="id" v-model="model" :table="field.table!" :required="field.required" :initial="current && typeof current === 'object' ? current : null" />
            <select v-else-if="field.type === 'enum'" :id="id" v-model="model" class="field"><option v-if="!field.required || !model" :value="null">{{ field.required ? 'Choose' : 'None' }}</option><option v-for="o in field.options" :key="o" :value="o">{{ words(o) }}</option></select>
            <textarea v-else-if="field.type === 'text' || field.type === 'longtext'" :id="id" v-model="model" class="field" :rows="field.type === 'longtext' ? 10 : 3" />
            <input v-else-if="field.type === 'file'" :id="id" type="file" class="field py-1.5 file:mr-3 file:rounded file:border-0 file:bg-secondary file:px-2" @change="model = ($event.target as HTMLInputElement).files?.[0]" />
            <template v-else-if="field.type === 'json'">
                <input v-if="isDays || isUnits || field.name === 'recipients'" :id="id" v-model.lazy="list" class="field" />
                <textarea v-else :id="id" :value="jsonText" class="field text-xs" rows="10" spellcheck="false" @input="parse(($event.target as HTMLTextAreaElement).value)" />
                <p v-if="isDays" class="mt-1 text-xs text-muted-foreground">sun for every Sunday, sat2 for the second Saturday. Separate with commas.</p>
                <p v-else-if="isUnits" class="mt-1 text-xs text-muted-foreground">Ids, separated by commas. Leave empty for everyone.</p>
                <p v-if="jsonError" class="mt-1 text-xs text-destructive">{{ jsonError }}</p>
            </template>
            <input v-else :id="id" v-model="model" class="field" :type="inputType" :inputmode="mode" :maxlength="field.max" :placeholder="field.default !== undefined ? String(field.default) : undefined" :aria-invalid="!!error" />
        </template>
        <p v-if="error" class="mt-1 text-xs text-destructive" role="alert">{{ error }}</p>
    </div>
</template>
