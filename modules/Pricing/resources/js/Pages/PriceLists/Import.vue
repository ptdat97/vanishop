<script setup lang="ts">
import { t } from '@admin/i18n';
import ImportPreview, { type ImportPreviewData } from '@admin/Components/ImportPreview.vue';
import MoneyText from '@admin/Components/MoneyText.vue';

type Line = {
    line: number;
    sku: string;
    product: string | null;
    current: number | null;
    new: number | null;
    current_compare: number | null;
    new_compare: number | null;
    status: string;
};

/** Xem trước nhập giá: giá đang có cạnh giá mới; chỉ dòng đổi giá hoặc SKU mới của bảng được ghi. */
defineProps<{
    priceList: { name: string; currency: string };
    preview: ImportPreviewData<Line>;
    statusLabels: Record<string, string>;
    urls: { back: string; apply: string | null };
}>();

const columns = [
    { key: 'sku', label: t('pricing::admin.price_lists_import.sku') },
    { key: 'current', label: t('pricing::admin.price_lists_import.current'), align: 'right' as const },
    { key: 'new', label: t('pricing::admin.price_lists_import.new'), align: 'right' as const },
    { key: 'compare', label: t('pricing::admin.price_lists_import.compare'), align: 'right' as const },
];

/** Mức đổi so với giá đang có, để thấy ngay giá gõ thiếu hoặc thừa số 0. */
function change(line: Line): string | null {
    if (!line.current || line.new === null || line.new === line.current) return null;
    const percent = Math.round(((line.new - line.current) / line.current) * 100);
    return `${percent < 0 ? '−' : '+'}${Math.abs(percent)}%`;
}
</script>

<template>
    <ImportPreview :title="t('pricing::admin.price_lists_import.title')" :subtitle="t('pricing::admin.price_lists_import.subtitle', { name: priceList.name })"
        :apply-label="t('pricing::admin.price_lists_import.apply', { count: (preview.summary.change ?? 0) + (preview.summary.new ?? 0) })" :preview="preview" :columns="columns"
        :status-labels="statusLabels" :writes="['change', 'new']" :row-label="(line) => line.sku" :urls="urls">
        <template #cell-sku="{ row }">
            <span class="font-mono">{{ row.sku }}</span>
            <div v-if="row.product" class="text-xs text-slate-500">{{ row.product }}</div>
        </template>
        <template #cell-current="{ row }">
            <MoneyText v-if="row.current !== null" :amount="row.current" :currency="priceList.currency" /><template v-else>—</template>
        </template>
        <template #cell-new="{ row }">
            <template v-if="row.new !== null">
                <MoneyText class="font-medium" :amount="row.new" :currency="priceList.currency" />
                <div v-if="change(row)" class="text-xs text-slate-500">{{ change(row) }}</div>
            </template>
            <template v-else>—</template>
        </template>
        <template #cell-compare="{ row }">
            <template v-if="row.current_compare !== null && row.current_compare !== row.new_compare">
                <MoneyText class="text-slate-400 line-through" :amount="row.current_compare" :currency="priceList.currency" />{{ ' ' }}
            </template>
            <MoneyText v-if="row.new_compare !== null" :amount="row.new_compare" :currency="priceList.currency" /><template v-else>—</template>
        </template>
    </ImportPreview>
</template>
