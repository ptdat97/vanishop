<script setup lang="ts">
import ArrowIcon from '@admin/Components/ArrowIcon.vue';
import { AdminChart } from '@admin/Components/Charts';
import DataTable from '@admin/Components/DataTable.vue';
import { t } from '@admin/i18n';
import { computed } from 'vue';
import Sparkline from './Sparkline.vue';
import { changePercent, hasChartData, type InsightData, useFormatValue } from './types';

const props = defineProps<{ data: InsightData }>();
const formatValue = useFormatValue();
const columns = computed(() =>
    props.data.kind === 'table' ? props.data.columns.map((column) => ({ key: column.key, label: column.label, align: column.format === 'text' ? ('left' as const) : ('right' as const), class: column.format === 'text' ? '' : 'tabular-nums' })) : [],
);
const change = computed(() => (props.data.kind === 'metric' ? changePercent(props.data.value, props.data.previous ?? null) : null));
</script>

<template>
    <div v-if="data.kind === 'metric'">
        <div class="text-2xl font-semibold tabular-nums">
            {{ formatValue(data.value, data.format) }}
        </div>
        <div v-if="data.previous !== null && data.previous !== undefined" class="mt-1 flex flex-wrap items-center gap-x-1.5 text-xs" :title="t('shared::admin.insights.previous_value', { value: formatValue(data.previous, data.format) })">
            <template v-if="change !== null">
                <span class="inline-flex items-center gap-0.5 font-medium tabular-nums" :class="change >= 0 ? 'text-emerald-700' : 'text-red-700'">
                    <ArrowIcon :name="change >= 0 ? 'arrow-up' : 'arrow-down'" class="size-3" />
                    {{ formatValue(Math.abs(change), 'percent') }}
                </span>
                <span class="text-slate-500">{{ t('shared::admin.insights.vs_previous') }}</span>
            </template>
            <span v-else-if="data.value > 0" class="font-medium text-emerald-700">{{ t('shared::admin.insights.new_this_period') }}</span>
            <span v-else class="text-slate-500">{{ t('shared::admin.insights.previous_value', { value: formatValue(data.previous, data.format) }) }}</span>
        </div>
        <div v-if="data.hint" class="mt-1 text-xs text-slate-500">
            {{ data.hint }}
        </div>
        <Sparkline v-if="data.trend && data.trend.length > 1" :values="data.trend" class="mt-3 h-8 w-full text-indigo-500" />
    </div>

    <DataTable v-else-if="data.kind === 'table'" :columns="columns" :rows="data.rows" bare>
        <template v-for="column in data.columns" :key="column.key" #[`cell-${column.key}`]="{ row }">{{ formatValue(row[column.key], column.format) }}</template>
    </DataTable>

    <AdminChart v-else-if="hasChartData(data)" :data="data" />
    <p v-else class="py-8 text-center text-sm text-slate-500">{{ t('shared::admin.insights.no_data') }}</p>
</template>
