<script setup lang="ts">
import { t } from '@admin/i18n';
import InsightView from '@admin/Components/Insights/InsightView.vue';
import PeriodPicker from '@admin/Components/Insights/PeriodPicker.vue';
import type { ChartData, MetricData, TableData } from '@admin/Components/Insights/types';
import PageHeader from '@admin/Components/PageHeader.vue';
import { secondaryButton } from '@admin/styles';
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    report: { key: string; label: string; description: string };
    period: { preset: string; start: string; end: string };
    presets: Record<string, string>;
    result: {
        summary: MetricData[];
        chart: ChartData | null;
        table: TableData;
    } | null;
}>();

const page = usePage();
const baseUrl = computed(() => page.url.split('?')[0]);
const errors = computed(() => (page.props.errors ?? {}) as Record<string, string>);
const query = computed(() =>
    new URLSearchParams(
        props.period.preset === 'custom'
            ? {
                  preset: 'custom',
                  start: props.period.start,
                  end: props.period.end,
              }
            : { preset: props.period.preset },
    ).toString(),
);
</script>

<template>
    <Head :title="report.label" />
    <PageHeader :title="report.label" :subtitle="report.description">
        <a v-if="result" :class="secondaryButton" :href="`${baseUrl}/export?${query}`">{{ t('extension::admin.reports_show.export_csv') }}</a>
    </PageHeader>

    <PeriodPicker :period="period" :presets="presets" :error="errors.period" class="mb-6" />

    <template v-if="result">
        <div v-if="result.summary.length" class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div v-for="metric in result.summary" :key="metric.label" class="rounded-lg border border-slate-200 bg-white p-4">
                <div class="mb-1 text-sm text-slate-500">
                    {{ metric.label }}
                </div>
                <InsightView :data="metric" />
            </div>
        </div>
        <section v-if="result.chart" class="mb-6 rounded-lg border border-slate-200 bg-white p-5">
            <h2 class="mb-3 text-sm font-medium text-slate-500">
                {{ result.chart.label }}
            </h2>
            <InsightView :data="result.chart" />
        </section>
        <section class="rounded-lg border border-slate-200 bg-white p-5">
            <InsightView :data="result.table" />
        </section>
    </template>
    <p v-else class="text-sm text-red-600">{{ t('extension::admin.reports_show.report_cannot_run_right_now') }}</p>
</template>
