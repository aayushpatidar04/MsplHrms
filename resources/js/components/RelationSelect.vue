<script setup lang="ts">
import { ComboboxAnchor, ComboboxContent, ComboboxEmpty, ComboboxInput, ComboboxItem, ComboboxPortal, ComboboxRoot, ComboboxTrigger, ComboboxViewport } from 'reka-ui';
import { ChevronsUpDown, X } from '@lucide/vue';
import { onMounted, ref, watch } from 'vue';

const props = defineProps<{ table: string; id?: string; placeholder?: string; initial?: { id: number; label: string } | null; required?: boolean }>();
const model = defineModel<number | null | undefined>();
type Option = { id: number; label: string };
const options = ref<Option[]>([]);
const chosen = ref<Option | undefined>(props.initial ?? undefined);
const term = ref('');
let timer: ReturnType<typeof setTimeout>;
let ticket = 0;

async function load(q = '', id?: number) {
    const mine = ++ticket;
    const r = await fetch(`/lookup/${props.table}?q=${encodeURIComponent(q)}${id ? `&id=${id}` : ''}`, { headers: { Accept: 'application/json' } });
    if (!r.ok || mine !== ticket) return [];
    return (await r.json()) as Option[];
}
async function search() {
    const found = await load(term.value);
    if (found.length || term.value) options.value = found;
}
watch(term, () => {
    clearTimeout(timer);
    timer = setTimeout(search, 200);
});
watch(model, async (v) => {
    if (!v) chosen.value = undefined;
    else if (chosen.value?.id !== v) chosen.value = (await load('', Number(v)))[0];
});
onMounted(async () => {
    if (model.value && !chosen.value) chosen.value = (await load('', Number(model.value)))[0];
});
function pick(value: unknown) {
    chosen.value = value as Option | undefined;
    model.value = chosen.value?.id ?? null;
}
</script>

<template>
    <ComboboxRoot :model-value="chosen" ignore-filter by="id" @update:model-value="pick" @update:open="(o) => o && search()">
        <ComboboxAnchor class="field flex items-center gap-1 pr-1">
            <ComboboxInput :id="id" class="min-w-0 flex-1 bg-transparent outline-none" autocomplete="off" :placeholder="placeholder ?? 'Type to search'" :display-value="(o: any) => o?.label ?? ''" @update:model-value="(v: string) => (term = v)" />
            <button v-if="chosen && !required" type="button" class="rounded p-1 text-muted-foreground hover:text-foreground" aria-label="Clear" @click="pick(undefined)"><X class="size-3.5" /></button>
            <ComboboxTrigger class="rounded p-1 text-muted-foreground" aria-label="Show options"><ChevronsUpDown class="size-3.5" /></ComboboxTrigger>
        </ComboboxAnchor>
        <ComboboxPortal>
            <ComboboxContent position="popper" :side-offset="4" class="z-[60] max-h-64 w-[var(--reka-combobox-trigger-width)] overflow-hidden rounded-md border bg-popover shadow-md">
                <ComboboxViewport class="p-1"><ComboboxEmpty class="px-2 py-3 text-sm text-muted-foreground">Nothing found</ComboboxEmpty><ComboboxItem v-for="o in options" :key="o.id" :value="o" class="cursor-pointer rounded px-2 py-1.5 text-sm outline-none data-[highlighted]:bg-accent">{{ o.label }}</ComboboxItem></ComboboxViewport>
            </ComboboxContent>
        </ComboboxPortal>
    </ComboboxRoot>
</template>
