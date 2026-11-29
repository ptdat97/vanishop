<script setup lang="ts">
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import { primaryButton, secondaryButton } from '@admin/styles';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CatalogTabs from '../../Components/CatalogTabs.vue';
import type { NavItem } from '../../types';

type Product = { code: string; lines: number[]; action: 'create' | 'update' | 'error'; name: string | null; new_skus: number; updated_skus: number; notes: string[]; errors: string[] };

/** Xem trước nhập sản phẩm (A4): chưa ghi gì cho tới khi bấm Áp dụng; sản phẩm lỗi được bỏ qua. */
const props = defineProps<{
    nav: NavItem[];
    preview: { token: string | null; file: string; products: Product[]; summary: { create: number; update: number; error: number } };
    urls: { back: string; apply: string | null };
    actionLabels: Record<Product['action'], string>;
}>();

const columns = [
    { key: 'code', label: t('catalog::admin.products_import.product_code'), class: 'font-mono' },
    { key: 'name', label: t('catalog::admin.products_import.name') },
    { key: 'lines', label: t('catalog::admin.products_import.lines') },
    { key: 'skus', label: 'SKU' },
    { key: 'action', label: t('catalog::admin.products_import.result') },
];
const view = ref<Product['action'] | 'all'>(props.urls.apply ? 'all' : 'error');
const results = computed(() => view.value === 'all' ? props.preview.products : props.preview.products.filter((product) => product.action === view.value));
const shown = computed(() => results.value.slice(0, 1000));
const filters = computed(() => [
    { key: 'all', label: t('catalog::admin.products_import.all_products', { total: props.preview.products.length }), count: props.preview.products.length },
    { key: 'create', label: t('catalog::admin.products_import.new_create', { create: props.preview.summary.create }), count: props.preview.summary.create },
    { key: 'update', label: t('catalog::admin.products_import.updates_update', { update: props.preview.summary.update }), count: props.preview.summary.update },
    { key: 'error', label: t('catalog::admin.products_import.errors_error', { error: props.preview.summary.error }), count: props.preview.summary.error },
] as const);
const applying = ref(false);

function apply(): void {
    if (!props.urls.apply || applying.value) return;
    applying.value = true;
    router.post(props.urls.apply, {}, { onFinish: () => (applying.value = false) });
}

function lineRange(lines: number[]): string {
    return lines.length === 1 ? String(lines[0]) : `${lines[0]}–${lines[lines.length - 1]}`;
}
</script>

<template>
    <div>
        <Head :title="t('catalog::admin.products_import.product_import_preview')" />
        <CatalogTabs :nav="nav" active="products" />
        <PageHeader :title="t('catalog::admin.products_import.preview_file', { file: preview.file })" :subtitle="t('catalog::admin.products_import.nothing_written_yet_check_then')">
            <Link :href="urls.back" :data="{ import: 1 }" :class="secondaryButton">{{ t('catalog::admin.products_import.choose_another_file') }}</Link>
            <button v-if="urls.apply" type="button" :class="primaryButton" :disabled="applying" data-apply @click="apply">
                {{ t('catalog::admin.products_import.apply_create_create_update_update', { create: preview.summary.create, update: preview.summary.update }) }}
            </button>
        </PageHeader>

        <div class="mb-4 flex flex-wrap gap-2">
            <button v-for="filter in filters" :key="filter.key" type="button" :aria-pressed="view === filter.key"
                :disabled="filter.count === 0 && filter.key !== view" :class="[secondaryButton, view === filter.key ? 'ring-2 ring-indigo-500' : '']"
                @click="view = filter.key">
                {{ filter.label }}
            </button>
        </div>
        <p v-if="!urls.apply" class="mb-4 text-sm text-slate-600">{{ t('catalog::admin.products_import.no_product_written_fix_errors') }}</p>

        <DataTable :columns="columns" :rows="shown" :row-key="(product) => product.code" :row-label="(product) => product.code" :empty-text="t('catalog::admin.products_import.file_has_no_product_rows')">
            <template #cell-name="{ row }">{{ row.name ?? '—' }}</template>
            <template #cell-lines="{ row }">{{ lineRange(row.lines) }}</template>
            <template #cell-skus="{ row }">
                <span v-if="row.new_skus">{{ t('catalog::admin.products_import.new_skus_new', { new_skus: row.new_skus }) }}</span>
                <span v-if="row.new_skus && row.updated_skus">, </span>
                <span v-if="row.updated_skus">{{ t('catalog::admin.products_import.updated_skus_updated', { updated_skus: row.updated_skus }) }}</span>
            </template>
            <template #cell-action="{ row }">
                <span :class="row.action === 'error' ? 'text-red-600' : row.action === 'create' ? 'text-emerald-700' : 'text-indigo-700'">{{ actionLabels[row.action] }}</span>
                <ul v-if="row.errors.length || row.notes.length" class="mt-1 list-inside list-disc text-xs">
                    <li v-for="error in row.errors" :key="error" class="text-red-600">{{ error }}</li>
                    <li v-for="note in row.notes" :key="note" class="text-slate-500">{{ note }}</li>
                </ul>
            </template>
        </DataTable>
        <p v-if="results.length > shown.length" class="mt-2 text-xs text-slate-500">{{ t('catalog::admin.products_import.only_first_1000_products_shown') }}</p>
    </div>
</template>
