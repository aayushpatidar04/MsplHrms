<script setup lang="ts">
import { useTheme } from '@/composables/useApp';
import { BarChart, LineChart } from 'echarts/charts';
import { GridComponent, LegendComponent, TooltipComponent } from 'echarts/components';
import { init, use, type ECharts } from 'echarts/core';
import { SVGRenderer } from 'echarts/renderers';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

use([BarChart, LineChart, GridComponent, LegendComponent, TooltipComponent, SVGRenderer]);
type Series = { name: string; values: (number | string | null)[] };
const props = withDefaults(defineProps<{ kind?: 'line' | 'bar' | 'rows' | 'stack'; labels: string[]; series: Series[]; title: string; format?: (v: number) => string; max?: number; height?: number }>(), { kind: 'line', height: 240 });
const box = ref<HTMLElement>();
const asTable = ref(false);
const { dark } = useTheme();
let chart: ECharts | null = null;
const show = (v: unknown) => (v === null || v === undefined ? 'No data' : props.format ? props.format(Number(v)) : String(v));
const css = (name: string) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
const many = computed(() => props.series.length > 1);

function draw() {
    if (!box.value) return;
    chart ??= init(box.value, undefined, { renderer: 'svg' });
    const ink = css('--chart-ink');
    const text = { color: ink, fontFamily: 'Archivo Variable, sans-serif', fontSize: 12 };
    const category = { type: 'category' as const, data: props.labels, axisLabel: { ...text, hideOverlap: true, width: props.kind === 'rows' ? 130 : undefined, overflow: 'truncate' as const }, axisTick: { show: false }, axisLine: { lineStyle: { color: css('--input') } }, inverse: props.kind === 'rows' };
    const value = { type: 'value' as const, max: props.max, axisLabel: { ...text, formatter: (v: number) => show(v) }, splitLine: { lineStyle: { color: css('--chart-grid') } }, splitNumber: 4, show: props.kind !== 'rows' };
    chart.setOption(
        {
            color: ['--chart-1', '--chart-2', '--chart-3', '--chart-4', '--chart-5'].map(css),
            grid: { left: 8, right: props.kind === 'rows' ? 56 : 14, top: many.value ? 34 : 14, bottom: 4, containLabel: true },
            legend: many.value ? { top: 0, left: 0, icon: 'roundRect', itemWidth: 12, itemHeight: 8, textStyle: text } : undefined,
            tooltip: { trigger: props.kind === 'rows' ? 'item' : 'axis', axisPointer: { type: props.kind === 'line' ? 'line' : 'shadow' }, backgroundColor: css('--popover'), borderColor: css('--border'), textStyle: { ...text, color: css('--popover-foreground') }, valueFormatter: show },
            xAxis: props.kind === 'rows' ? value : category,
            yAxis: props.kind === 'rows' ? category : value,
            series: props.series.map((s) => {
                const data = s.values.map((v) => (v === null ? null : Number(v)));
                return props.kind === 'line'
                    ? { type: 'line', name: s.name, data, lineStyle: { width: 2 }, symbolSize: 8, showSymbol: data.length < 20, itemStyle: { borderColor: css('--chart-surface'), borderWidth: 2 } }
                    : { type: 'bar', name: s.name, data, stack: props.kind === 'stack' ? 'all' : undefined, barMaxWidth: 22, itemStyle: { borderRadius: props.kind === 'rows' ? [0, 4, 4, 0] : props.kind === 'stack' ? 0 : [4, 4, 0, 0], borderColor: css('--chart-surface'), borderWidth: props.kind === 'stack' ? 1 : 0 }, label: props.kind === 'rows' ? { show: true, position: 'right', ...text, formatter: (p: any) => show(p.value) } : undefined };
            }) as any,
        },
        true,
    );
}
let observer: ResizeObserver;
onMounted(() => {
    draw();
    observer = new ResizeObserver(() => chart?.resize());
    observer.observe(box.value!);
});
onBeforeUnmount(() => {
    observer?.disconnect();
    chart?.dispose();
});
watch(() => [props.labels, props.series, dark.value], () => requestAnimationFrame(draw), { deep: true });
</script>

<template>
    <figure>
        <figcaption class="mb-2 flex items-baseline justify-between gap-3"><span class="text-sm font-semibold">{{ title }}</span><button type="button" class="text-xs text-muted-foreground hover:text-foreground hover:underline" data-chrome @click="asTable = !asTable">{{ asTable ? 'Show chart' : 'Show table' }}</button></figcaption>
        <div v-show="!asTable" ref="box" :style="{ height: `${height}px` }" role="img" :aria-label="`Chart: ${title}. Use Show table for the figures.`" />
        <div v-if="asTable" class="overflow-auto" :style="{ maxHeight: `${height}px` }">
            <table class="tbl"><thead><tr><th>{{ title }}</th><th v-for="s in series" :key="s.name" class="num">{{ s.name }}</th></tr></thead><tbody><tr v-for="(l, i) in labels" :key="i"><td>{{ l }}</td><td v-for="s in series" :key="s.name" class="num">{{ show(s.values[i]) }}</td></tr></tbody></table>
        </div>
    </figure>
</template>
