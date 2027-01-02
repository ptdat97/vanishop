<script setup lang="ts">
import PriceInput from '@admin/Components/PriceInput.vue';
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import ExtensionActions from '@admin/Components/Extensions/ExtensionActions.vue';
import ExtensionFilters from '@admin/Components/Extensions/ExtensionFilters.vue';
import FileInput from '@admin/Components/FileInput.vue';
import Offcanvas from '@admin/Components/Offcanvas.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import { cleanQuery, useListQuery, type ListSortState } from '@admin/list';
import Select from '@admin/Components/Select.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { getJson } from '@admin/http';
import { labelOptions, recordOptions } from '@admin/options';
import ListFilterBar from '@admin/Components/ListFilterBar.vue';
import { extensionChips, filterChips } from '@admin/listFilters';
import { inputClass, primaryButton, secondaryButton } from '@admin/styles';
import { toast } from '@admin/toast';
import type { ExtensionList, ListPageProps } from '@admin/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import ProductBulkClassification from '../../Components/ProductBulkClassification.vue';
import ProductBulkCustoms from '../../Components/ProductBulkCustoms.vue';
import type { CatalogLabels } from '../../types';

const props = defineProps<{
    baseUrl: string;
    labels: CatalogLabels;
    filters: { q: string; status: string | null; category: number | null; brand: string | null; collection: number | null; missing: string | null };
    filterOptions: Record<'categories' | 'brands' | 'collections', Array<{ id: number; label: string; automatic?: boolean }>> & { missing: Record<string, string> };
    sort: ListSortState | null;
    /** Lượt nhập file chạy nền vừa bắt đầu — hỏi tiến độ ở URL này. */
    importRunUrl: string | null;
    products: Array<{ id: number; product_code: string; name: string | null; brand: string | null; status: string; skus: number; image_url: string | null; missing: string[] }>;
    pagination: ListPageProps;
    canManage: boolean;
    classificationUrl: string | null;
    /** Điền dữ liệu hải quan hàng loạt; null khi cửa hàng chỉ bán bằng một tiền tệ. */
    customs: { url: string; countries: Array<{ value: string; label: string }>; abroad: boolean } | null;
    canManagePrices: boolean;
    fileUrls: { export: string; import: string };
    extensions: ExtensionList;
}>();

const baseUrl = computed(() => props.baseUrl);
const page = usePage();
const appliedFilters = computed(() => ({ ...props.filters, ext: props.extensions.filterValues }));
const filters = reactive({
    q: props.filters.q,
    status: props.filters.status ?? '',
    category: props.filters.category ?? ('' as const),
    brand: props.filters.brand ?? '',
    collection: props.filters.collection ?? ('' as const),
    missing: props.filters.missing ?? '',
    ext: { ...props.extensions.filterValues },
});
const filterQuery = computed(() => cleanQuery({ ...filters, q: filters.q.trim() }));
const filterKey = (query: ReturnType<typeof cleanQuery>): string => JSON.stringify(query, Object.keys(query).concat(Object.keys(query.ext ?? {})).sort());
const draftKey = computed(() => filterKey(filterQuery.value));
const appliedKey = computed(() => filterKey(cleanQuery(appliedFilters.value)));
const list = useListQuery(() => baseUrl.value);
const resultsReady = computed(() => draftKey.value === appliedKey.value && !list.loading.value);
const brandOptions = computed(() => [{ value: 'none', label: t('catalog::admin.products_index.no_brand') }, ...props.filterOptions.brands.map((item) => ({ value: String(item.id), label: item.label }))]);
const chips = computed(() => [
    ...filterChips([
        { key: 'q', label: t('shared::admin.list_filter_bar.search'), value: props.filters.q },
        { key: 'status', label: t('catalog::admin.products_index.status'), value: props.filters.status, options: props.labels.product_status },
        { key: 'category', label: t('catalog::admin.products_form.category'), value: props.filters.category, options: recordOptions(props.filterOptions.categories) },
        { key: 'brand', label: t('catalog::admin.products_index.brand'), value: props.filters.brand, options: brandOptions.value },
        { key: 'collection', label: t('catalog::admin.products_index.collections'), value: props.filters.collection, options: recordOptions(props.filterOptions.collections) },
        { key: 'missing', label: t('catalog::admin.products_index.missing_data'), value: props.filters.missing, options: props.filterOptions.missing },
    ]),
    ...extensionChips(props.extensions.filters, props.extensions.filterValues),
]);
const classificationOptions = computed(() => ({ ...props.filterOptions, collections: props.filterOptions.collections.filter((collection) => !collection.automatic) }));
const selected = ref<number[]>([]);
// "Chọn tất cả kết quả lọc" (A5): id mọi sản phẩm khớp bộ lọc đang áp dụng (tối đa 2000) — thao tác hàng loạt nhận danh sách này.
const matching = ref<{ ids: number[]; total: number; capped: boolean } | null>(null);
const loadingMatching = ref(false);
const actionIds = computed(() => resultsReady.value && !loadingMatching.value ? (matching.value?.ids ?? selected.value) : []);
let selectionRevision = 0;
let filterTimer: ReturnType<typeof setTimeout> | null = null;

function updateSelection(ids: number[]): void {
    selectionRevision++;
    matching.value = null;
    selected.value = resultsReady.value ? ids : [];
}

function keepVisibleSelection(): void {
    const visible = new Set(props.products.map((product) => product.id));
    updateSelection(selected.value.filter((id) => visible.has(id)));
}

watch(
    () => props.products,
    () => (matching.value = null),
);

watch(appliedFilters, (next, previous) => {
    if (filterTimer === null && draftKey.value === filterKey(cleanQuery(previous))) {
        Object.assign(filters, {
            q: next.q, status: next.status ?? '', category: next.category ?? '', brand: next.brand ?? '',
            collection: next.collection ?? '', missing: next.missing ?? '', ext: { ...next.ext },
        });
    }
});

watch(draftKey, () => {
    updateSelection([]);
    if (filterTimer !== null) {
        clearTimeout(filterTimer);
        filterTimer = null;
    }
    if (!resultsReady.value) {
        filterTimer = setTimeout(() => search(), 300);
    }
});

async function selectAllMatching(): Promise<void> {
    if (!resultsReady.value || loadingMatching.value) return;
    loadingMatching.value = true;
    const { ext, ...applied } = appliedFilters.value;
    const query = { ...applied, ...Object.fromEntries(Object.entries(ext).map(([key, value]) => [`ext[${key}]`, value])) };
    const revision = selectionRevision;
    const products = props.products;
    try {
        const result = await getJson<NonNullable<typeof matching.value>>(`${baseUrl.value}/ids`, query);
        if (revision === selectionRevision && products === props.products && resultsReady.value) {
            const ids = new Set(result.ids);
            selected.value = products.filter((product) => ids.has(product.id)).map((product) => product.id);
            matching.value = result;
        }
    } catch {
        if (revision === selectionRevision && products === props.products) {
            toast(t('catalog::admin.products_index.select_results_failed'), 'error');
        }
    } finally {
        loadingMatching.value = false;
    }
}
const editingPriceId = ref<number | null>(null);
const priceDraft = ref<number | null>(null);
const priceError = ref('');
const savingPrice = ref(false);
// Sửa tồn trong ô (cửa hàng một kho): Inventory gửi sẵn URL lưu, kho và tồn từng màu/size; chỉ gửi ô đã đổi.
type StockEdit = { url: string; location_id: number; rows: Array<{ variant_id: number; label: string; on_hand: number }> };
const editingStockId = ref<number | null>(null);
const stockDraft = ref<Record<number, string>>({});
const stockError = ref('');
const savingStock = ref(false);
const columns = [
    { key: 'image', label: '', class: 'w-16' },
    { key: 'name', label: t('catalog::admin.products_index.products'), class: 'font-medium' },
    { key: 'product_code', label: t('catalog::admin.products_index.code'), class: 'font-mono text-xs', sortable: true },
    { key: 'brand', label: t('catalog::admin.products_index.brand') },
    { key: 'skus', label: 'SKU' },
    { key: 'status', label: t('catalog::admin.products_index.status'), sortable: true },
];

// Nhập/xuất file (A4): mỗi SKU một dòng; file xuất là mẫu để nhập lại; nhập → trang xem trước, chưa ghi gì.
const showImport = ref(new URLSearchParams(page.url.split('?')[1]).get('import') === '1');
const importForm = useForm<{ file: File | null }>({ file: null });

function submitImport(): void {
    importForm.post(props.fileUrls.import, { forceFormData: true });
}

function search(pageNumber = 1, pageSize = props.pagination.per_page, sort = props.sort): void {
    if (filterTimer !== null) {
        clearTimeout(filterTimer);
        filterTimer = null;
    }
    list.visit({ ...filterQuery.value, ...list.sortQuery(sort), page: pageNumber, per_page: pageSize });
}

/** Bỏ một chip: đổi ô lọc → bộ lọc tự áp (như khi chọn). */
function removeFilter(key: string): void {
    if (key.startsWith('ext.')) {
        filters.ext = { ...filters.ext, [key.slice(4)]: '' };
    } else {
        Object.assign(filters, { [key]: '' });
    }
}

function changePageSize(pageSize: number): void {
    search(1, pageSize);
}

function editProductUrl(product: { id: number }): string {
    const query = new URLSearchParams(page.url.split('?')[1]);
    query.delete('import');
    query.delete('import_run');
    const url = `${baseUrl.value}/${product.id}/edit`;

    return query.size ? `${url}?${new URLSearchParams({ list_query: query.toString() })}` : url;
}

function openPriceEditor(productId: number, amount: number | null): void {
    editingPriceId.value = productId;
    priceDraft.value = amount;
    priceError.value = '';
}

function closePriceEditor(): void {
    editingPriceId.value = null;
    priceError.value = '';
}

function openStockEditor(productId: number, edit: StockEdit): void {
    editingStockId.value = productId;
    stockDraft.value = Object.fromEntries(edit.rows.map((row) => [row.variant_id, String(row.on_hand)]));
    stockError.value = '';
}

function closeStockEditor(): void {
    editingStockId.value = null;
    stockError.value = '';
}

function saveStock(edit: StockEdit): void {
    if (savingStock.value) {
        return;
    }
    const changes = edit.rows
        .filter((row) => stockDraft.value[row.variant_id] !== '' && Number(stockDraft.value[row.variant_id]) !== row.on_hand)
        .map((row) => ({ location_id: edit.location_id, variant_id: row.variant_id, on_hand: Number(stockDraft.value[row.variant_id]), expected: row.on_hand }));
    if (!changes.length) {
        closeStockEditor();
        return;
    }

    stockError.value = '';
    savingStock.value = true;
    router.post(edit.url, { changes, reason: t('catalog::admin.products_index.quick_edit_product_list') }, {
        preserveScroll: true,
        onError: (errors) => {
            stockError.value = Object.values(errors)[0] ?? t('catalog::admin.products_index.could_not_update_stock');
        },
        onSuccess: () => {
            editingStockId.value = null;
        },
        onFinish: () => {
            savingStock.value = false;
        },
    });
}

function savePrice(url: string): void {
    if (editingPriceId.value === null || savingPrice.value) {
        return;
    }

    priceError.value = '';
    savingPrice.value = true;
    router.put(url, { amount: priceDraft.value }, {
        preserveScroll: true,
        onError: (errors) => {
            priceError.value = errors.amount ?? t('catalog::admin.products_index.could_not_update_price');
        },
        onSuccess: () => {
            editingPriceId.value = null;
        },
        onFinish: () => {
            savingPrice.value = false;
        },
    });
}

// Nhập file lớn chạy nền: hỏi tiến độ mỗi 2 giây; xong thì tải lại danh sách.
type ImportRun = { label: string; progress: number; finished: boolean; failed_jobs: number; counts: { created: number; updated: number; failed_rows: number }; errors: string[] };
const importRun = ref<ImportRun | null>(null);
let importTimer: ReturnType<typeof setTimeout> | null = null;
async function pollImport(): Promise<void> {
    if (!props.importRunUrl) return;
    try {
        importRun.value = (await getJson<{ data: ImportRun }>(props.importRunUrl)).data;
    } catch {
        importRun.value = null;
        return;
    }
    if (importRun.value.finished) {
        router.reload({ only: ['products', 'pagination'] });
        return;
    }
    importTimer = setTimeout(pollImport, 2000);
}
void pollImport();
onBeforeUnmount(() => {
    if (importTimer !== null) clearTimeout(importTimer);
    if (filterTimer !== null) clearTimeout(filterTimer);
});
</script>

<template>
    <div>
        <Head :title="t('catalog::admin.products_index.products')" />
        <PageHeader :title="t('catalog::admin.products_index.products')" :subtitle="t('catalog::admin.products_index.total_products', { total: pagination.total })">
            <a :href="fileUrls.export" :class="secondaryButton" data-export>{{ t('catalog::admin.products_index.export_file') }}</a>
            <button v-if="canManage" type="button" :class="secondaryButton" data-import-toggle @click="showImport = !showImport">{{ t('catalog::admin.products_index.import_file') }}</button>
            <Link v-if="canManage" :href="`${baseUrl}/create`" :class="primaryButton">{{ t('catalog::admin.products_index.add_product') }}</Link>
        </PageHeader>

        <section v-if="importRun" class="mb-4 rounded-lg border border-slate-200 bg-white p-4 text-sm" role="status" aria-live="polite" data-import-run>
            <p class="font-medium">{{ importRun.label }}</p>
            <div class="mt-2 h-2 overflow-hidden rounded bg-slate-100"><div class="h-full bg-indigo-600 transition-all" :style="{ width: `${importRun.progress}%` }"></div></div>
            <p class="mt-2 text-slate-600">
                {{ importRun.finished ? t('catalog::admin.products_index.import_run_done') : t('catalog::admin.products_index.import_run_progress', { progress: importRun.progress }) }}
                {{ t('catalog::admin.products_index.import_run_counts', { created: importRun.counts.created, updated: importRun.counts.updated }) }}
                <template v-if="importRun.counts.failed_rows || importRun.failed_jobs">{{ t('catalog::admin.products_index.import_run_failed', { rows: importRun.counts.failed_rows }) }}</template>
            </p>
            <ul v-if="importRun.errors.length" class="mt-2 max-h-48 list-disc overflow-y-auto pl-5 text-red-700">
                <li v-for="(error, index) in importRun.errors" :key="index">{{ error }}</li>
            </ul>
        </section>

        <Offcanvas v-if="canManage" v-model:open="showImport" :title="t('catalog::admin.products_index.import_file')" :dirty="importForm.file !== null && !importForm.processing">
        <form id="product-import-form" class="grid gap-3 text-sm" data-import @submit.prevent="submitImport">
            <p>{{ t('catalog::admin.products_index.excel_xlsx_csv_file_one') }} <strong>{{ t('catalog::admin.products_index.product_code') }}</strong> {{ t('catalog::admin.products_index.form_one_product_use_export') }}</p>
            <p class="text-xs text-slate-500">{{ t('catalog::admin.products_index.import_prices_include_tax') }}</p>
            <FileInput v-model="importForm.file" accept=".xlsx,.csv" :max-kb="20480" :label="t('catalog::admin.products_index.choose_file')" :progress="importForm.progress?.percentage ?? null" />
            <p v-for="(error, key) in importForm.errors" :key="key" class="text-red-600">{{ error }}</p>
        </form>
            <template #footer>
                <button type="submit" form="product-import-form" :class="primaryButton" :disabled="!importForm.file || importForm.processing">{{ t('catalog::admin.products_index.preview') }}</button>
            </template>
        </Offcanvas>

        <ListFilterBar :list="list" :chips="chips" data-product-filters @submit="search()" @remove="removeFilter">
            <div class="@container w-full space-y-2">
                <div class="flex flex-wrap gap-2">
                    <div class="min-w-0 basis-full @5xl:flex-[2_1_15rem]"><input v-model="filters.q" :class="inputClass" type="search" :placeholder="t('catalog::admin.products_index.search_name_code_accents_optional')" :aria-label="t('catalog::admin.products_index.search_products')" /></div>
                    <div class="min-w-0 flex-[1_1_8.5rem]"><Select v-model="filters.status" :options="labelOptions(labels.product_status)" :empty-label="t('catalog::admin.products_index.all_statuses')" :aria-label="t('catalog::admin.products_index.status')" /></div>
                    <div v-if="filterOptions.categories.length" class="min-w-0 flex-[1_1_8.5rem]"><Select v-model="filters.category" :options="recordOptions(filterOptions.categories)" :empty-label="t('catalog::admin.products_index.all_categories')" :aria-label="t('catalog::admin.products_index.category_including_subcategories')" /></div>
                    <div class="min-w-0 flex-[1_1_8.5rem]"><Select v-model="filters.brand" :options="brandOptions" :empty-label="t('catalog::admin.products_index.all_brands')" :aria-label="t('catalog::admin.products_index.brand')" /></div>
                    <div v-if="filterOptions.collections.length" class="min-w-0 flex-[1_1_8.5rem]"><Select v-model="filters.collection" :options="recordOptions(filterOptions.collections)" :empty-label="t('catalog::admin.products_index.all_collections')" :aria-label="t('catalog::admin.products_index.collections')" /></div>
                    <div class="min-w-0 flex-[1_1_8.5rem]"><Select v-model="filters.missing" :options="labelOptions(filterOptions.missing)" :empty-label="t('catalog::admin.products_index.complete_missing_data')" :aria-label="t('catalog::admin.products_index.missing_data')" /></div>
                </div>
                <div v-if="extensions.filters.length" class="flex flex-wrap items-center gap-2 [&>button[role=combobox]]:w-auto">
                    <ExtensionFilters v-model="filters.ext" :filters="extensions.filters" />
                </div>
            </div>
        </ListFilterBar>

        <div v-show="actionIds.length" class="mb-2 flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 bg-white p-2 text-sm" data-product-bulk-bar>
            <span v-if="!matching" class="px-2 font-medium text-slate-700">{{ t('catalog::admin.products_index.count_selected', { count: actionIds.length }) }}</span>
            <ProductBulkClassification v-if="classificationUrl" :ids="actionIds" :url="classificationUrl" :options="classificationOptions" @saved="keepVisibleSelection" />
            <ProductBulkCustoms v-if="customs" :ids="actionIds" :url="customs.url" :countries="customs.countries" :abroad="customs.abroad" @saved="keepVisibleSelection" />
            <ExtensionActions :actions="extensions.actions" :ids="actionIds" :selection-description="t('catalog::admin.products_index.products_2')" />
        </div>
        <div v-if="matching" class="mb-2 rounded-md border border-indigo-200 bg-indigo-50 px-3 py-2 text-sm text-indigo-900" data-select-matching>
            {{ t('catalog::admin.products_index.all_count_products_matching_filter', { count: matching.ids.length }) }}<span v-if="matching.capped"> {{ t('catalog::admin.products_index.most_count_total_narrow_filter', { count: matching.ids.length, total: matching.total }) }}</span>.
            <button type="button" class="ml-1 underline" @click="updateSelection(products.map((product) => product.id))">{{ t('catalog::admin.products_index.select_only_page') }}</button>
            <button type="button" class="ml-3 underline" @click="updateSelection([])">{{ t('catalog::admin.products_index.clear_selection') }}</button>
        </div>
        <div v-else-if="extensions.actions.length && pagination.total > products.length" class="mb-2 text-sm" data-select-matching>
            <button type="button" class="font-medium text-indigo-700 underline disabled:opacity-50" :disabled="!resultsReady || loadingMatching" @click="selectAllMatching">{{ t('catalog::admin.products_index.select_all_total_products_matching', { total: pagination.total }) }}</button>
        </div>
        <DataTable :selected="selected" :columns="columns" :rows="products" :extensions="extensions" :sort="sort" :loading="!resultsReady" :list="list" @update:selected="updateSelection" @sort="(next) => search(1, pagination.per_page, next)" :row-label="(product) => product.product_code" :row-url="canManage ? editProductUrl : undefined" :empty-text="t('catalog::admin.products_index.no_products')">
            <template #cell-image="{ row }">
                <component
                    :is="canManage ? Link : 'div'"
                    :href="canManage ? `${editProductUrl(row)}#product-common-images` : undefined"
                    :aria-label="canManage ? t('catalog::admin.products_form.common_images') : undefined"
                    :title="canManage ? t('catalog::admin.products_form.common_images') : undefined"
                    class="flex h-12 w-10 items-center justify-center rounded bg-slate-100 text-slate-500"
                    data-product-image
                >
                    <img v-if="row.image_url" :src="row.image_url" alt="" class="h-full w-full rounded object-cover" />
                    <span v-else-if="canManage" aria-hidden="true">+</span>
                </component>
            </template>
            <template #cell-name="{ row }">
                <span>{{ row.name ?? '—' }}</span>
                <!-- Thiếu dữ liệu: chỉ icon (rê chuột xem nhanh); chi tiết ở trang sửa sản phẩm. -->
                <span
                    v-if="row.missing.length"
                    class="ml-1.5 inline-flex items-center gap-0.5 align-middle text-xs font-normal text-amber-600"
                    role="img"
                    :title="t('catalog::admin.products_index.missing_count_items', { count: row.missing.length, items: row.missing.join(', ') })"
                    :aria-label="t('catalog::admin.products_index.missing_count_items', { count: row.missing.length, items: row.missing.join(', ') })"
                    data-missing
                >
                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z" /><path d="M12 9v4" /><path d="M12 17h.01" /></svg>
                    {{ row.missing.length }}
                </span>
            </template>
            <template #cell-brand="{ row }">{{ row.brand ?? '—' }}</template>
            <template #cell-price="{ row, value, editValue, url }">
                <div v-if="canManagePrices && url" class="min-w-52">
                    <form v-if="editingPriceId === row.id" class="flex flex-wrap items-center gap-2" @submit.prevent="savePrice(url)">
                        <label class="sr-only" :for="`base-price-${row.id}`">{{ t('catalog::admin.products_index.list_price_every_size') }}</label>
                        <PriceInput
                            :id="`base-price-${row.id}`"
                            v-model="priceDraft"
                            class="w-36"
                            :min="1"
                            :max="1000000000"
                            required
                            :placeholder="t('catalog::admin.products_index.new_price')"
                        />
                        <button type="submit" :class="primaryButton" :disabled="savingPrice">{{ savingPrice ? t('catalog::admin.products_index.saving') : t('catalog::admin.products_index.save') }}</button>
                        <button type="button" :class="secondaryButton" :disabled="savingPrice" @click="closePriceEditor">{{ t('catalog::admin.products_index.cancel') }}</button>
                        <span v-if="priceError" class="basis-full text-xs text-rose-700" role="alert">{{ priceError }}</span>
                        <span class="basis-full text-xs text-slate-500">{{ t('catalog::admin.products_index.current_count_apply_new_list', { count: value }) }}</span>
                    </form>
                    <div v-else class="flex items-start justify-between gap-2">
                        <span>{{ value }}</span>
                        <button type="button" class="shrink-0 text-indigo-600 hover:underline" @click="openPriceEditor(row.id, editValue as number | null)">{{ t('catalog::admin.products_index.edit') }}</button>
                    </div>
                </div>
                <span v-else>{{ value }}</span>
            </template>
            <template #cell-stock="{ row, value, editValue, url }">
                <form v-if="editValue && editingStockId === row.id" class="min-w-52 space-y-1" data-stock-editor @submit.prevent="saveStock(editValue as StockEdit)" @click.stop>
                    <label v-for="line in (editValue as StockEdit).rows" :key="line.variant_id" class="flex items-center justify-between gap-2 text-xs">
                        <span class="text-slate-600">{{ line.label }}</span>
                        <input v-model="stockDraft[line.variant_id]" :class="inputClass" class="w-20 text-right tabular-nums" type="number" min="0" max="1000000" step="1" required :aria-label="t('catalog::admin.products_index.stock_label', { label: line.label })" />
                    </label>
                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <button type="submit" :class="primaryButton" :disabled="savingStock">{{ savingStock ? t('catalog::admin.products_index.saving') : t('catalog::admin.products_index.save') }}</button>
                        <button type="button" :class="secondaryButton" :disabled="savingStock" @click="closeStockEditor">{{ t('catalog::admin.products_index.cancel') }}</button>
                    </div>
                    <span v-if="stockError" class="block text-xs text-rose-700" role="alert">{{ stockError }}</span>
                    <span class="block text-xs text-slate-500">{{ t('catalog::admin.products_index.actual_stock_warehouse_before_subtracting') }}</span>
                </form>
                <div v-else class="flex items-start justify-between gap-2">
                    <Link v-if="url" :href="url" class="text-indigo-600 hover:underline" :aria-label="t('catalog::admin.products_index.open_stock_grid_product_code', { product_code: row.name ?? row.product_code })">{{ value }}</Link>
                    <span v-else>{{ value }}</span>
                    <button v-if="editValue" type="button" class="shrink-0 text-indigo-600 hover:underline" data-stock-edit @click.stop="openStockEditor(row.id, editValue as StockEdit)">{{ t('catalog::admin.products_index.edit') }}</button>
                </div>
            </template>
            <template #cell-status="{ row }">
                <StatusBadge :label="labels.product_status[row.status] ?? row.status" :tone="row.status === 'active' ? 'success' : row.status === 'draft' ? 'warning' : 'neutral'" />
            </template>
        </DataTable>

        <Pagination :page="pagination" @change="search" @per-page-change="changePageSize" />
    </div>
</template>
