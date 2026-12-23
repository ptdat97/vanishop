<script setup lang="ts">
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { confirmAction } from '@admin/confirm';
import { dangerButton, secondaryButton } from '@admin/styles';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { InventoryLabels } from '../../labels';

type Line = {
    id: number;
    location: string;
    sku: string;
    classification: string;
    expected: number;
    actual: number;
    difference: number;
    note: string | null;
    detected_at: string | null;
    resolved_at: string | null;
    resolution: string | null;
};

type Hold = {
    key: string;
    label: string;
    status: string | null;
    url: string | null;
    items: string;
    action: 'release' | 'commit' | null;
};

const props = defineProps<{
    backUrl: string;
    labels: InventoryLabels;
    run: {
        id: number;
        source: string;
        source_label: string;
        checked: number;
        discrepancies: number;
        repaired: number;
        open: number;
        started_at: string | null;
        finished_at: string | null;
    };
    lines: Line[];
    holds: Hold[];
    /** null = thiếu quyền sửa tồn. */
    settleUrl: string | null;
}>();

const columns = [
    { key: 'location', label: 'Kho', class: 'font-mono text-xs' },
    { key: 'sku', label: 'SKU', class: 'font-mono text-xs' },
    { key: 'classification', label: t('inventory::admin.reconciliations_show.difference_type') },
    { key: 'expected', label: t('inventory::admin.reconciliations_show.expected'), align: 'right' as const },
    { key: 'actual', label: t('inventory::admin.reconciliations_show.current'), align: 'right' as const },
    { key: 'difference', label: t('inventory::admin.reconciliations_show.difference'), align: 'right' as const, class: 'font-medium' },
    { key: 'resolution', label: t('inventory::admin.reconciliations_show.status') },
];

const holdColumns = computed(() => [
    { key: 'label', label: t('inventory::admin.reconciliations_show.order') },
    { key: 'status', label: t('inventory::admin.reconciliations_show.status') },
    { key: 'items', label: t('inventory::admin.reconciliations_show.held_items') },
    ...(props.settleUrl ? [{ key: 'actions', label: t('inventory::admin.reconciliations_show.actions'), align: 'right' as const }] : []),
]);
const processing = ref(false);

async function settle(hold: Hold): Promise<void> {
    if (!props.settleUrl || !hold.action) return;
    const release = hold.action === 'release';
    const confirmed = await confirmAction({
        title: t(release ? 'inventory::admin.reconciliations_show.confirm_release' : 'inventory::admin.reconciliations_show.confirm_commit', { order: hold.label }),
        message: t(release ? 'inventory::admin.reconciliations_show.confirm_release_message' : 'inventory::admin.reconciliations_show.confirm_commit_message', { items: hold.items }),
        confirmLabel: t(release ? 'inventory::admin.reconciliations_show.release' : 'inventory::admin.reconciliations_show.commit'),
        tone: release ? 'primary' : 'danger',
    });
    if (confirmed === false) return;
    router.post(props.settleUrl, { key: hold.key, action: hold.action }, {
        preserveScroll: true,
        onStart: () => (processing.value = true),
        onFinish: () => (processing.value = false),
    });
}

const title = computed(() => t('inventory::admin.reconciliations_show.reconciliation_id_source_label', { id: props.run.id, source_label: props.run.source_label }));
</script>

<template>
    <Head :title="t('inventory::admin.reconciliations_show.stock_reconciliation')" />
    <PageHeader :back-url="backUrl" :title="title" :subtitle="t('inventory::admin.reconciliations_show.difference_expected_actual_open_lines')" />

    <dl class="mb-6 grid grid-cols-2 gap-3 rounded-lg border border-slate-200 bg-white p-5 text-sm sm:grid-cols-5">
        <div><dt class="text-slate-500">{{ t('inventory::admin.reconciliations_show.source') }}</dt><dd class="mt-1 font-medium">{{ run.source_label }}</dd></div>
        <div><dt class="text-slate-500">{{ t('inventory::admin.reconciliations_show.started') }}</dt><dd class="mt-1">{{ run.started_at }}</dd></div>
        <div><dt class="text-slate-500">{{ t('inventory::admin.reconciliations_show.checked') }}</dt><dd class="mt-1">{{ run.checked }}</dd></div>
        <div><dt class="text-slate-500">{{ t('inventory::admin.reconciliations_show.differences') }}</dt><dd class="mt-1">{{ run.discrepancies }}</dd></div>
        <div><dt class="text-slate-500">{{ t('inventory::admin.reconciliations_show.resolved_open') }}</dt><dd class="mt-1">{{ run.repaired }} / {{ run.open }}</dd></div>
    </dl>

    <section v-if="holds.length" class="mb-6">
        <h2 class="text-sm font-semibold text-slate-900">{{ t('inventory::admin.reconciliations_show.holds_title') }}</h2>
        <p class="mt-1 mb-3 text-sm text-slate-500">{{ t('inventory::admin.reconciliations_show.holds_help') }}</p>
        <DataTable :columns="holdColumns" :rows="holds" :row-key="(row) => row.key">
            <template #cell-label="{ row }">
                <Link v-if="row.url" :href="row.url" class="font-medium text-indigo-600 hover:underline">{{ row.label }}</Link>
                <span v-else class="font-medium">{{ row.label }}</span>
            </template>
            <template #cell-actions="{ row }">
                <button v-if="row.action" type="button" data-settle-hold :class="row.action === 'release' ? secondaryButton : dangerButton" :disabled="processing" @click="settle(row)">
                    {{ row.action === 'release' ? t('inventory::admin.reconciliations_show.release') : t('inventory::admin.reconciliations_show.commit') }}
                </button>
                <span v-else class="text-xs text-slate-500">{{ t('inventory::admin.reconciliations_show.check_by_hand') }}</span>
            </template>
        </DataTable>
    </section>

    <DataTable :columns="columns" :rows="lines" :row-class="() => 'align-top'" :empty-text="t('inventory::admin.reconciliations_show.session_has_no_differences')">
        <template #cell-classification="{ row }">{{ labels.discrepancy[row.classification] ?? row.classification }}</template>
        <template #cell-difference="{ row }">{{ row.difference > 0 ? `+${row.difference}` : row.difference }}</template>
        <template #cell-resolution="{ row }">
            <StatusBadge v-if="row.resolution" :label="labels.resolution[row.resolution] ?? row.resolution" :tone="row.resolution === 'rejected' ? 'warning' : 'success'" />
            <StatusBadge v-else :label="t('inventory::admin.reconciliations_show.open')" tone="danger" />
            <div v-if="row.note" class="mt-1 max-w-md text-xs text-slate-500">{{ row.note }}</div>
        </template>
    </DataTable>
</template>
