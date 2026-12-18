<script setup lang="ts">
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import FormField from '@admin/Components/FormField.vue';
import MoneyText from '@admin/Components/MoneyText.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Select from '@admin/Components/Select.vue';
import { useMoney } from '@admin/money';
import { primaryButton, secondaryButton } from '@admin/styles';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

type Line = {
    line: number;
    tracking: string;
    amount: number | null;
    fee: number | null;
    expected: number | null;
    existing_fee: number | null;
    fee_state: 'new' | 'same' | 'conflict' | null;
    status: string;
    order_number: string | null;
    order_url: string | null;
};

/** Xem trước bảng kê COD (A9): chưa ghi gì cho tới khi bấm Áp dụng; dòng lệch vào hàng đợi "Đối soát lệch". */
const props = defineProps<{
    preview: {
        token: string | null;
        file: string;
        lines: Line[];
        summary: Record<string, number>;
        total: number;
        fee_conflicts: number;
        columns: { headers: string[]; tracking: number | null; amount: number | null; fee: number | null; remembered: boolean };
    };
    statusLabels: Record<string, string>;
    urls: { back: string; apply: string | null; columns: string | null };
}>();

const money = useMoney();

/** Cột của file (L42): chọn lại khi tiêu đề của hãng không được nhận ra; lựa chọn được nhớ theo mẫu file khi áp dụng. */
const columns = reactive({ tracking: props.preview.columns.tracking, amount: props.preview.columns.amount, fee: props.preview.columns.fee });
const headerOptions = computed(() =>
    props.preview.columns.headers.map((header, index) => ({ value: index as number | null, label: `${index + 1}. ${header || '—'}` })),
);
const columnsChanged = computed(
    () => columns.tracking !== props.preview.columns.tracking || columns.amount !== props.preview.columns.amount || columns.fee !== props.preview.columns.fee,
);
const remapping = ref(false);

function remap(): void {
    if (!props.urls.columns) return;
    remapping.value = true;
    router.post(props.urls.columns, { ...columns }, { onFinish: () => (remapping.value = false) });
}

const overwriteFees = ref(false);

const tableColumns = [
    { key: 'line', label: t('fulfillment::admin.cod_statements_preview.lines') },
    { key: 'tracking', label: t('fulfillment::admin.cod_statements_preview.tracking_number'), class: 'font-mono' },
    { key: 'order', label: t('fulfillment::admin.cod_statements_preview.order') },
    { key: 'amount', label: t('fulfillment::admin.cod_statements_preview.carrier_recorded_cod') },
    { key: 'expected', label: t('fulfillment::admin.cod_statements_preview.shipment_cod') },
    { key: 'fee', label: t('fulfillment::admin.cod_statements_preview.carrier_fee') },
    { key: 'status', label: t('fulfillment::admin.cod_statements_preview.result') },
];
const MISMATCH = ['amount_mismatch', 'not_found', 'not_delivered'];
const onlyIssues = ref(false);
const shown = computed(() => (onlyIssues.value ? props.preview.lines.filter((line) => line.status !== 'matched') : props.preview.lines).slice(0, 1000));
const matched = computed(() => props.preview.summary.matched ?? 0);
const mismatched = computed(() => MISMATCH.reduce((sum, status) => sum + (props.preview.summary[status] ?? 0), 0));
const applying = ref(false);

function apply(): void {
    if (!props.urls.apply) return;
    applying.value = true;
    router.post(props.urls.apply, { overwrite_fees: overwriteFees.value }, { onFinish: () => (applying.value = false) });
}

function tone(status: string): string {
    return ['matched', 'returned', 'fee_only'].includes(status) ? 'text-emerald-700' : MISMATCH.includes(status) ? 'text-red-600' : 'text-slate-500';
}
</script>

<template>
    <Head :title="t('fulfillment::admin.cod_statements_preview.cod_statement_preview')" />
    <PageHeader :back-url="urls.back" :title="t('fulfillment::admin.cod_statements_preview.cod_statement_file', { file: preview.file })" :subtitle="t('fulfillment::admin.cod_statements_preview.nothing_written_yet_matching_rows')">
        <button v-if="urls.apply" type="button" :class="primaryButton" :disabled="applying" data-apply @click="apply">
            {{ t('fulfillment::admin.cod_statements_preview.apply_matched_matched_mismatched_mismatched', { matched, mismatched }) }}
        </button>
    </PageHeader>

    <div class="mb-4 flex flex-wrap gap-2 text-sm">
        <span class="rounded-full bg-emerald-50 px-3 py-1 text-emerald-800">{{ t('fulfillment::admin.cod_statements_preview.matched_matched', { matched }) }} <MoneyText :amount="preview.total" /></span>
        <span v-for="(count, status) in preview.summary" v-show="status !== 'matched'" :key="status" class="rounded-full px-3 py-1" :class="MISMATCH.includes(String(status)) ? 'bg-red-50 text-red-700' : 'bg-slate-100'">
            {{ statusLabels[status] ?? status }}: {{ count }}
        </span>
    </div>
    <form v-if="urls.columns" class="mb-4 rounded-lg border border-slate-200 bg-white p-4 text-sm" data-statement-columns @submit.prevent="remap">
        <h2 class="font-semibold">{{ t('fulfillment::admin.cod_statements_preview.columns') }}</h2>
        <p class="mb-3 text-xs text-slate-500">
            {{ preview.columns.remembered ? t('fulfillment::admin.cod_statements_preview.columns_remembered') : t('fulfillment::admin.cod_statements_preview.columns_help') }}
        </p>
        <div class="grid gap-3 sm:grid-cols-3">
            <FormField :label="t('fulfillment::admin.cod_statements_preview.column_tracking')" for="statement-column-tracking" required>
                <Select id="statement-column-tracking" v-model="columns.tracking" :options="headerOptions" :empty-label="t('fulfillment::admin.cod_statements_preview.column_none')" :empty-value="null" />
            </FormField>
            <FormField :label="t('fulfillment::admin.cod_statements_preview.column_amount')" for="statement-column-amount" required>
                <Select id="statement-column-amount" v-model="columns.amount" :options="headerOptions" :empty-label="t('fulfillment::admin.cod_statements_preview.column_none')" :empty-value="null" />
            </FormField>
            <FormField :label="t('fulfillment::admin.cod_statements_preview.column_fee')" for="statement-column-fee">
                <Select id="statement-column-fee" v-model="columns.fee" :options="headerOptions" :empty-label="t('fulfillment::admin.cod_statements_preview.column_none')" :empty-value="null" />
            </FormField>
        </div>
        <button type="submit" :class="[secondaryButton, 'mt-3']" :disabled="!columnsChanged || remapping" data-statement-remap>
            {{ t('fulfillment::admin.cod_statements_preview.apply_columns') }}
        </button>
    </form>

    <label v-if="urls.apply && preview.fee_conflicts" class="mb-4 flex items-center gap-2 text-sm" data-overwrite-fees>
        <input v-model="overwriteFees" type="checkbox" />
        {{ t('fulfillment::admin.cod_statements_preview.overwrite_fees', { count: preview.fee_conflicts }) }}
    </label>
    <p v-if="!urls.apply" class="mb-4 text-sm text-slate-600">{{ t('fulfillment::admin.cod_statements_preview.no_rows_write_file_missing') }}</p>
    <label class="mb-2 flex items-center gap-2 text-sm"><input v-model="onlyIssues" type="checkbox" /> {{ t('fulfillment::admin.cod_statements_preview.show_only_mismatched_rows') }}</label>

    <DataTable :columns="tableColumns" :rows="shown" :row-key="(line) => `${line.line}`" :row-label="(line) => line.tracking" :empty-text="t('fulfillment::admin.cod_statements_preview.file_has_no_shipment_rows')">
        <template #cell-order="{ row }">
            <Link v-if="row.order_url" :href="row.order_url" class="text-indigo-600 hover:underline">{{ row.order_number ?? '—' }}</Link>
            <span v-else>—</span>
        </template>
        <template #cell-amount="{ row }"><MoneyText v-if="row.amount !== null" :amount="row.amount" /><span v-else>—</span></template>
        <template #cell-expected="{ row }"><MoneyText v-if="row.expected !== null" :amount="row.expected" /><span v-else>—</span></template>
        <template #cell-fee="{ row }">
            <MoneyText v-if="row.fee !== null" :amount="row.fee" /><span v-else>—</span>
            <div v-if="row.fee_state === 'conflict'" class="text-xs text-amber-700" data-fee-was>
                {{ t('fulfillment::admin.cod_statements_preview.fee_was', { fee: money(row.existing_fee ?? 0) }) }}
            </div>
        </template>
        <template #cell-status="{ row }"><span :class="tone(row.status)">{{ statusLabels[row.status] ?? row.status }}</span></template>
    </DataTable>
    <p v-if="preview.lines.length > 1000" class="mt-2 text-xs text-slate-500">{{ t('fulfillment::admin.cod_statements_preview.only_first_1000_rows_shown') }}</p>
</template>
