<script setup lang="ts">
import { t } from '@admin/i18n';
import { useAdminForm } from '@admin/forms';
import DataTable from '@admin/Components/DataTable.vue';
import ExtensionActions from '@admin/Components/Extensions/ExtensionActions.vue';
import ExtensionFilters from '@admin/Components/Extensions/ExtensionFilters.vue';
import ListFilterBar from '@admin/Components/ListFilterBar.vue';
import { extensionChips, filterChips } from '@admin/listFilters';
import ExtensionTools from '@admin/Components/Extensions/ExtensionTools.vue';
import FileInput from '@admin/Components/FileInput.vue';
import Offcanvas from '@admin/Components/Offcanvas.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import Select from '@admin/Components/Select.vue';
import { confirmAction } from '@admin/confirm';
import { getJson } from '@admin/http';
import { useListQuery } from '@admin/list';
import { labelOptions } from '@admin/options';
import { inputClass, primaryButton, secondaryButton } from '@admin/styles';
import type { ExtensionList, ListPageProps } from '@admin/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import type { InventoryLabels } from '../../labels';

type Level = { on_hand: number; reserved: number; safety_stock: number; available: number };
type Variant = { id: number; sku: string; product_code: string; product_name: string; options_label: string; status: string; sellable: number; tracked: boolean; levels: Level[] };
type Product = { product_code: string; product_name: string; tracked: boolean; sellable: number; variants: Variant[] };
type Row = Variant & { first: boolean; product: Product; index: number };
type StockLocation = { id: number; code: string; name: string; external: boolean; online: boolean };
type Criteria = { q: string; product: string; filter: 'all' | 'out' | 'low'; options: Record<string, string>; ext?: Record<string, string> };
type OptionFilter = { code: string; name: string; values: string[] };

/**
 * Tồn kho: sản phẩm × kho. Tìm theo tên sản phẩm, mã hoặc SKU; lọc theo giá trị tuỳ chọn (màu, size…), hết hàng / sắp hết. Gõ số vào ô rồi Lưu,
 * hoặc chọn nhiều SKU (cả sản phẩm, cả trang, mọi kết quả lọc) để sửa hàng loạt tại một kho. Enter = xuống ô dưới.
 */
const props = defineProps<{
    labels: InventoryLabels;
    bulkRun: { url: string } | null;
    urls: { base: string; batch: string; bulk: string; change: string; export: string; import: string; movements: string; regions: string; locations: string | null; default_location: string | null; main_location: string | null };
    mainLocation: { id: number; name: string; address: string | null; region_code: string | null; lock_version: number } | null;
    query: Criteria;
    optionFilters: OptionFilter[];
    pagination: ListPageProps;
    /** Tổng SKU khớp bộ lọc (phân trang theo sản phẩm). */
    variantTotal: number;
    threshold: number;
    warnings: { no_location: boolean; no_online_location: boolean };
    locations: StockLocation[];
    products: Product[];
    canAdjust: boolean;
    /** Loại lý do nhân viên chọn khi trừ tồn. */
    reductionCauses: string[];
    /** Cột/lọc/thao tác hàng loạt/công cụ của plugin theo SKU (EP v3 X1). */
    extensions: ExtensionList;
}>();

const page = usePage<{ errors: Record<string, string> }>();
// PHP trả mảng rỗng `[]` khi không lọc tuỳ chọn → chuẩn hoá thành object.
const criteria = reactive<Criteria>({ ...props.query, options: { ...(Array.isArray(props.query.options) ? {} : props.query.options) } });
/** Bộ lọc của plugin (EP v3 X1). */
const ext = reactive<Record<string, string>>({ ...(Array.isArray(props.query.ext) ? {} : (props.query.ext ?? {})) });
const filterOptions = computed(() => [
    { value: 'all', label: t('inventory::admin.stock_index.all') },
    { value: 'out', label: t('inventory::admin.stock_index.out_stock_online') },
    { value: 'low', label: t('inventory::admin.stock_index.low_stock_threshold', { threshold: props.threshold }) },
]);
const valueOptions = (filter: OptionFilter) => filter.values.map((code) => ({ value: code, label: code }));
const appliedOptions = computed<Record<string, string>>(() => (Array.isArray(props.query.options) ? {} : (props.query.options ?? {})));
const chips = computed(() => [
    ...filterChips([
        { key: 'q', label: t('shared::admin.list_filter_bar.search'), value: props.query.q },
        { key: 'product', label: t('inventory::admin.stock_index.product_code'), value: props.query.product },
        { key: 'filter', label: t('inventory::admin.stock_index.availability'), value: props.query.filter === 'all' ? '' : props.query.filter, options: filterOptions.value },
        ...props.optionFilters.map((filter) => ({ key: `opt.${filter.code}`, label: filter.name, value: appliedOptions.value[filter.code] })),
    ]),
    ...extensionChips(props.extensions.filters, Array.isArray(props.query.ext) ? {} : (props.query.ext ?? {})),
]);
const rows = computed<Row[]>(() => {
    let index = 0;
    return props.products.flatMap((product) => product.variants.map((variant, position) => ({ ...variant, first: position === 0, product, index: index++ })));
});
const columns = computed(() => [
    ...(props.canAdjust ? [{ key: 'select', label: '' }] : []),
    { key: 'product', label: t('inventory::admin.stock_index.product_sku'), class: 'min-w-44' },
    { key: 'sellable', label: t('inventory::admin.stock_index.sellable_online'), align: 'right' as const },
    ...props.locations.map((location, index) => ({ key: `location-${index}`, label: location.code })),
    { key: 'actions', label: '', align: 'right' as const },
]);
const editableLocations = computed(() => props.locations.filter((location) => !location.external));

/* ---------- Sửa từng ô ---------- */
/** Ô đang sửa: "kho:variant" → số tồn mới. */
const edits = reactive<Record<string, number>>({});
const reason = ref('');
const saving = ref(false);
const dirty = computed(() => Object.keys(edits).length);
const cellKey = (location: StockLocation, row: Variant) => `${location.id}:${row.id}`;
const editable = (location: StockLocation) => props.canAdjust && !location.external;

function onInput(location: StockLocation, row: Variant, index: number, raw: string): void {
    const value = Number.parseInt(raw, 10);
    const key = cellKey(location, row);
    if (Number.isNaN(value) || value < 0 || value === row.levels[index].on_hand) {
        delete edits[key];
    } else {
        edits[key] = value;
    }
}

/** Enter (Shift+Enter: lên) chuyển sang ô cùng kho ở dòng kế — gõ số kiểm kê liên tục bằng bàn phím. */
function moveFocus(event: KeyboardEvent, rowIndex: number, locationIndex: number): void {
    event.preventDefault();
    const target = document.querySelector<HTMLInputElement>(`[data-cell="${rowIndex + (event.shiftKey ? -1 : 1)}-${locationIndex}"]`);
    target?.focus();
    target?.select();
}

function discard(): void {
    for (const key of Object.keys(edits)) delete edits[key];
    reason.value = '';
}

function save(): void {
    const changes = rows.value.flatMap((row) =>
        props.locations.flatMap((location, index) => {
            const value = edits[cellKey(location, row)];
            return value === undefined ? [] : [{ location_id: location.id, variant_id: row.id, on_hand: value, expected: row.levels[index].on_hand }];
        }),
    );
    saving.value = true;
    router.post(props.urls.batch, { changes, reason: reason.value || null }, { preserveScroll: true, onSuccess: discard, onFinish: () => (saving.value = false) });
}

/* ---------- Lọc, phân trang ---------- */
const list = useListQuery(() => props.urls.base);

function params(overrides: Partial<Criteria> & { page?: number; per_page?: number } = {}): Record<string, string | number | Record<string, string> | undefined> {
    const merged = { ...criteria, ...overrides };
    return {
        q: merged.q.trim() || undefined, product: merged.product || undefined, filter: merged.filter === 'all' ? undefined : merged.filter,
        opt: Object.fromEntries(Object.entries(merged.options).filter(([, code]) => code !== '')),
        ext: Object.fromEntries(Object.entries(ext).filter(([, value]) => value !== '')), page: overrides.page && overrides.page > 1 ? overrides.page : undefined,
        per_page: overrides.per_page ?? props.pagination.per_page,
    };
}

/** Còn ô chưa lưu thì hỏi trước khi rời kết quả đang xem. */
async function canLeave(): Promise<boolean> {
    return !dirty.value || (await confirmAction({ title: t('inventory::admin.stock_index.discard_dirty_unsaved_cells', { dirty: dirty.value }), confirmLabel: t('inventory::admin.stock_index.discard_changes'), tone: 'danger' })) !== false;
}

async function visit(query: Record<string, string | number | Record<string, string> | undefined>): Promise<void> {
    if (!(await canLeave())) return;
    discard();
    clearSelection();
    list.visit(query);
}

function find(): void {
    void visit(params({ product: '' }));
}

function changePageSize(perPage: number): void {
    void visit(params({ page: 1, per_page: perPage }));
}

function removeFilter(key: string): void {
    if (key.startsWith('ext.')) {
        ext[key.slice(4)] = '';
    } else if (key.startsWith('opt.')) {
        criteria.options[key.slice(4)] = '';
    } else {
        Object.assign(criteria, { [key]: key === 'filter' ? 'all' : '' });
    }
    void visit(params());
}

function clearFilters(): void {
    Object.assign(criteria, { q: '', product: '', filter: 'all', options: {} });
    Object.keys(ext).forEach((key) => (ext[key] = ''));
    void visit({});
}

/* ---------- Chọn nhiều + sửa hàng loạt ---------- */
const selected = ref<number[]>([]);
/** Chọn mọi SKU khớp bộ lọc (kể cả trang khác) — server tự lấy danh sách theo điều kiện lọc. */
const allMatching = ref(false);
const pageIds = computed(() => rows.value.map((row) => row.id));
const pageAllSelected = computed(() => pageIds.value.length > 0 && pageIds.value.every((id) => selected.value.includes(id)));
const selectedCount = computed(() => (allMatching.value ? props.variantTotal : selected.value.length));
const selectionScope = computed(() => (allMatching.value ? t('inventory::admin.stock_index.matching_filter_every_page') : t('inventory::admin.stock_index.current_page')));
watch(selected, () => {
    if (!pageAllSelected.value) allMatching.value = false;
});

function clearSelection(): void {
    selected.value = [];
    allMatching.value = false;
}

function toggle(ids: number[], on: boolean): void {
    selected.value = on ? [...new Set([...selected.value, ...ids])] : selected.value.filter((id) => !ids.includes(id));
}

const productIds = (product: Product) => product.variants.map((variant) => variant.id);
const productSelected = (product: Product) => productIds(product).every((id) => selected.value.includes(id));

const causeOptions = props.reductionCauses.map((cause) => ({ value: cause, label: props.labels.reduction_cause[cause] ?? cause }));
type Change = { action: string; quantity: number; cause: string; reason: string };
/** Trừ tồn: chọn loại lý do, chữ tự do chỉ bắt buộc khi chọn "khác". */
const reduces = (change: Change): boolean => change.action === 'adjust' && change.quantity < 0;
const reasonRequired = (change: Change): boolean => (reduces(change) ? change.cause === 'other' : change.action === 'adjust');

const bulk = reactive({ location_id: null as number | null, action: 'set', quantity: 0, cause: '', reason: '' });
const bulkIncomplete = computed(() => (reduces(bulk) && !bulk.cause) || (reasonRequired(bulk) && !bulk.reason.trim()));
const bulkActions = computed(() => labelOptions(props.labels.bulk_action));
const bulkLocationOptions = computed(() =>
    props.locations
        .filter((location) => bulk.action === 'safety' || !location.external)
        .map((location) => ({ value: location.id, label: `${location.code} — ${location.name}` })),
);
const bulkProcessing = ref(false);
watch(
    () => props.locations,
    () => {
        bulk.location_id ??= editableLocations.value.find((location) => location.online)?.id ?? editableLocations.value[0]?.id ?? null;
    },
    { immediate: true },
);

async function applyBulk(): Promise<void> {
    const location = props.locations.find((item) => item.id === bulk.location_id);
    if (!location) return;
    const action = bulk.action === 'zero' ? 'set' : bulk.action;
    const quantity = bulk.action === 'zero' ? 0 : bulk.quantity;
    const what: Record<string, string> = {
        set: t('inventory::admin.stock_index.set_stock_quantity', { quantity }),
        adjust: `${quantity >= 0 ? t('inventory::admin.stock_index.add') : t('inventory::admin.stock_index.subtract')} ${Math.abs(quantity)}`,
        safety: t('inventory::admin.stock_index.set_safety_stock_quantity', { quantity }),
    };
    const confirmed = await confirmAction({
        title: t('inventory::admin.stock_index.action_selected_count_skus_selection', { action: what[action], selected_count: selectedCount.value, selection_scope: selectionScope.value, code: location.code }),
        message: t('inventory::admin.stock_index.movement_recorded_hint', { prefix: action === 'adjust' ? t('inventory::admin.stock_index.adjust_skip_hint') : '' }),
        confirmLabel: t('inventory::admin.stock_index.apply'),
    });
    if (confirmed === false) return;

    bulkProcessing.value = true;
    router.post(
        props.urls.bulk,
        {
            location_id: location.id, action, quantity, cause: reduces(bulk) ? bulk.cause : null, reason: bulk.reason || null,
            ...(allMatching.value ? { all: true, criteria: props.query } : { variant_ids: selected.value }),
        },
        { preserveScroll: true, onSuccess: () => { clearSelection(); bulk.cause = ''; bulk.reason = ''; }, onFinish: () => (bulkProcessing.value = false) },
    );
}

/* ---------- Thao tác nâng cao một ô ---------- */
const advanced = ref<null | { sku: string; location: string }>(null);
const form = useForm({ location_id: 0, variant_id: 0, action: 'adjust', quantity: 0, cause: '', reason: '' });
const advancedActions = computed(() => labelOptions(props.labels.stock_action).filter((option) => option.value !== 'count'));

function openAdvanced(row: Variant, location: StockLocation): void {
    form.reset();
    form.clearErrors();
    form.location_id = location.id;
    form.variant_id = row.id;
    advanced.value = { sku: row.sku, location: location.code };
}

function submitAdvanced(): void {
    form.transform((data) => ({ ...data, cause: reduces(data) ? data.cause : null })).post(props.urls.change, { preserveScroll: true, onSuccess: () => (advanced.value = null) });
}

/* ---------- Kho chính (cửa hàng một kho) ---------- */
const editingLocation = ref(false);
const { form: locationForm, save: saveLocationForm } = useAdminForm({
    name: props.mainLocation?.name ?? '', address: props.mainLocation?.address ?? '', region_code: props.mainLocation?.region_code ?? '', lock_version: props.mainLocation?.lock_version ?? 0,
}, { lockVersion: () => props.mainLocation?.lock_version });

// Vùng (tỉnh, bang) chọn từ danh mục địa giới của cửa hàng (plugin, vd. vani.provinces-vn); không có danh mục → nhập mã tay.
const regions = ref<Array<{ value: string; label: string }>>([]);
const regionLabel = ref('');
watch(editingLocation, async (open) => {
    // Đóng khung mà không lưu → bỏ thay đổi (không còn "dữ liệu chưa lưu" ẩn khi rời trang).
    if (!open) locationForm.resetAndClearErrors();
    if (!open || regions.value.length) return;
    try {
        const response = await getJson<{ data: Array<{ code: string; name: string }>; meta: { labels: { region: string } | null } }>(props.urls.regions);
        regionLabel.value = response.meta.labels?.region ?? '';
        regions.value = response.data.map((region) => ({ value: region.code, label: region.name }));
    } catch {
        regions.value = [];
    }
});

function saveLocation(): void {
    if (props.urls.main_location) saveLocationForm('put', props.urls.main_location, { onSuccess: () => (editingLocation.value = false) });
}

/* ---------- Nhập CSV, kho mặc định ---------- */
const importForm = useForm<{ file: File | null; location_id: number | null }>({ file: null, location_id: null });
const importLocations = computed(() => editableLocations.value.map((location) => ({ value: location.id, label: `${location.code} — ${location.name}` })));
const showImport = ref(false);

function submitImport(): void {
    importForm.post(props.urls.import, { forceFormData: true });
}

function createDefault(): void {
    if (props.urls.default_location) router.post(props.urls.default_location, {}, { preserveScroll: true });
}

// Việc hàng loạt chạy nền (L20): hỏi tiến độ mỗi 2 giây; xong thì tải lại lưới tồn và hiện kết quả.
type RunStatus = { id: string; label: string; progress: number; finished: boolean; failed_jobs: number; counts: { updated: number; unchanged: number; skipped: number; conflicts: number } };
const run = ref<RunStatus | null>(null);
let runTimer: ReturnType<typeof setTimeout> | null = null;
async function pollRun(): Promise<void> {
    if (!props.bulkRun) return;
    try {
        run.value = (await getJson<{ data: RunStatus }>(props.bulkRun.url)).data;
    } catch {
        run.value = null;
        return;
    }
    if (run.value.finished) {
        router.reload({ only: ['products', 'pagination', 'variantTotal'] });
        return;
    }
    runTimer = setTimeout(pollRun, 2000);
}
pollRun();
onBeforeUnmount(() => runTimer && clearTimeout(runTimer));
</script>

<template>
    <Head :title="t('inventory::admin.stock_index.inventory')" />
    <PageHeader :title="t('inventory::admin.stock_index.inventory')" :subtitle="t('inventory::admin.stock_index.type_stock_into_cells_enter')">
        <a :href="urls.export" :class="secondaryButton">{{ t('inventory::admin.stock_index.export_csv') }}</a>
        <button v-if="canAdjust && locations.length" type="button" :class="secondaryButton" @click="showImport = !showImport">{{ t('inventory::admin.stock_index.import_csv') }}</button>
        <button v-if="urls.main_location" type="button" :class="secondaryButton" @click="editingLocation = !editingLocation">{{ t('inventory::admin.stock_index.main_warehouse') }}</button>
    </PageHeader>
    <ExtensionTools :tools="extensions.tools ?? []" />
    <section v-if="run" class="mb-4 rounded-lg border border-slate-200 bg-white p-4 text-sm" role="status" aria-live="polite" data-bulk-run>
        <p class="font-medium">{{ run.label }}</p>
        <div class="mt-2 h-2 overflow-hidden rounded bg-slate-100"><div class="h-full bg-indigo-600 transition-all" :style="{ width: `${run.progress}%` }"></div></div>
        <p class="mt-2 text-slate-600">
            <template v-if="run.finished">{{ t('inventory::admin.stock_index.finished') }} </template><template v-else>{{ t('inventory::admin.stock_index.running_progress', { progress: run.progress }) }} </template>
            {{ t('inventory::admin.stock_index.recorded_updated', { updated: run.counts.updated }) }}<template v-if="run.counts.unchanged">{{ t('inventory::admin.stock_index.unchanged_unchanged', { unchanged: run.counts.unchanged }) }}</template><template v-if="run.counts.conflicts">{{ t('inventory::admin.stock_index.conflicts_conflicts_stock_changed_after', { conflicts: run.counts.conflicts }) }}</template><template v-if="run.counts.skipped">{{ t('inventory::admin.stock_index.skipped_skipped', { skipped: run.counts.skipped }) }}</template><template v-if="run.failed_jobs">{{ t('inventory::admin.stock_index.failed_jobs_failed_batches_see', { failed_jobs: run.failed_jobs }) }}</template>.
        </p>
    </section>
    <Offcanvas v-if="urls.main_location && mainLocation" v-model:open="editingLocation" :title="t('inventory::admin.stock_index.main_warehouse')" :dirty="locationForm.isDirty && !locationForm.processing">
    <form id="main-location-form" class="grid gap-3 text-sm" data-main-location @submit.prevent="saveLocation">
        <p>{{ t('inventory::admin.stock_index.store_s_main_warehouse_need') }} <strong>{{ t('inventory::admin.stock_index.warehouse_operations') }}</strong>.</p>
        <input v-model="locationForm.name" :class="inputClass" :placeholder="t('inventory::admin.stock_index.warehouse_name')" :aria-label="t('inventory::admin.stock_index.warehouse_name')" />
        <input v-model="locationForm.address" :class="inputClass" :placeholder="t('inventory::admin.stock_index.address')" :aria-label="t('inventory::admin.stock_index.address')" />
        <Select v-if="regions.length" v-model="locationForm.region_code" :options="regions" :empty-label="`— ${regionLabel} —`" empty-value="" :aria-label="regionLabel" data-region-select />
        <input v-else v-model="locationForm.region_code" :class="inputClass" :placeholder="t('inventory::admin.stock_index.region_code')" :aria-label="t('inventory::admin.stock_index.region_code')" />
        <p v-for="(error, key) in locationForm.errors" :key="key" class="text-red-600">{{ error }}</p>
    </form>
        <template #footer>
            <button type="submit" form="main-location-form" :class="primaryButton" :disabled="locationForm.processing">{{ t('inventory::admin.stock_index.save') }}</button>
        </template>
    </Offcanvas>

    <div v-if="warnings.no_location" class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm" data-no-location>
        <p class="font-medium">{{ t('inventory::admin.stock_index.store_has_no_warehouse_every') }}</p>
        <p class="mt-1 text-slate-600">{{ t('inventory::admin.stock_index.create_main_warehouse_ships_online') }}</p>
        <button v-if="urls.default_location" type="button" :class="[primaryButton, 'mt-3']" @click="createDefault">{{ t('inventory::admin.stock_index.create_main_warehouse') }}</button>
        <p v-else class="mt-2 text-slate-600">{{ t('inventory::admin.stock_index.ask_store_owner_create_main') }}</p>
    </div>
    <div v-else-if="warnings.no_online_location" class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm">
        {{ t('inventory::admin.stock_index.no_warehouse_has_ships_online') }}
        <Link v-if="urls.locations" :href="urls.locations" class="underline">{{ t('inventory::admin.stock_index.warehouses_stores') }}</Link><span v-else>{{ t('inventory::admin.stock_index.warehouses_stores_warehouse_operations_plugin') }}</span>.
    </div>

    <Offcanvas v-model:open="showImport" :title="t('inventory::admin.stock_index.import_csv')" :dirty="importForm.file !== null && !importForm.processing">
    <form id="stock-import-form" class="grid gap-3 text-sm" data-stock-import @submit.prevent="submitImport">
        <p>{{ t('inventory::admin.stock_index.csv_file_columns') }} <code>sku</code>, <code>on_hand</code> {{ t('inventory::admin.stock_index.optional') }} <code>location</code> {{ t('inventory::admin.stock_index.warehouse_code_export_csv_file') }}</p>
        <FileInput v-model="importForm.file" accept=".csv,text/csv" :max-kb="2048" :label="t('inventory::admin.stock_index.choose_csv_file')" :progress="importForm.progress?.percentage ?? null" />
        <Select v-model="importForm.location_id" :options="importLocations" :empty-label="t('inventory::admin.stock_index.warehouse_rows_without_location_column')" :empty-value="null" />
        <p v-for="(error, key) in importForm.errors" :key="key" class="text-red-600">{{ error }}</p>
    </form>
        <template #footer>
            <button type="submit" form="stock-import-form" :class="primaryButton" :disabled="!importForm.file || importForm.processing">{{ t('inventory::admin.stock_index.preview') }}</button>
        </template>
    </Offcanvas>

    <ListFilterBar :list="list" :chips="chips" :can-leave="canLeave" @submit="find" @remove="removeFilter" @clear="clearFilters">
        <input v-model="criteria.q" :class="[inputClass, 'max-w-sm']" :placeholder="t('inventory::admin.stock_index.product_name_silk_dress_code')" :aria-label="t('inventory::admin.stock_index.search')" />
        <div class="flex-[1_1_9rem] sm:w-44 sm:flex-none"><Select v-model="criteria.filter" :options="filterOptions" :aria-label="t('inventory::admin.stock_index.availability')" /></div>
        <div v-for="filter in optionFilters" :key="filter.code" class="flex-[1_1_9rem] sm:w-36 sm:flex-none">
            <Select
                :model-value="criteria.options[filter.code] ?? ''"
                :options="valueOptions(filter)"
                :empty-label="t('inventory::admin.stock_index.all_name', { name: filter.name.toLowerCase() })"
                empty-value=""
                :aria-label="filter.name"
                @update:model-value="(code) => (criteria.options[filter.code] = String(code ?? ''))"
            />
        </div>
        <ExtensionFilters v-model="ext" :filters="extensions.filters" />
        <button type="submit" :class="primaryButton">{{ t('inventory::admin.stock_index.filter') }}</button>
    </ListFilterBar>

    <div v-if="locations.length" data-stock-grid>
        <DataTable :columns="columns" :rows="rows" :list="list" :row-class="(row) => (row.first ? 'align-top border-t-2 border-slate-200' : 'align-top')" :row-label="(row) => row.sku" :empty-text="t('inventory::admin.stock_index.no_matching_products')">
            <template #head-select>
                <label><input type="checkbox" :checked="pageAllSelected" :aria-label="t('inventory::admin.stock_index.select_whole_page')" @change="toggle(pageIds, ($event.target as HTMLInputElement).checked)" /></label>
            </template>
            <template #cell-select="{ row }">
                <label><input v-model="selected" type="checkbox" :value="row.id" :aria-label="t('inventory::admin.stock_index.select_sku', { sku: row.sku })" /></label>
            </template>
            <template v-for="(location, index) in locations" :key="location.id" #[`head-location-${index}`]>
                {{ location.code }}
                <span v-if="location.external" class="ml-1 text-amber-600">{{ t('inventory::admin.stock_index.synced') }}</span>
                <span v-else-if="!location.online" class="ml-1 text-slate-400">{{ t('inventory::admin.stock_index.not_sold_online') }}</span>
            </template>
            <template #cell-product="{ row }">
                <div v-if="row.first" class="mb-1 flex flex-wrap items-center gap-x-2">
                    <input
                        v-if="canAdjust" type="checkbox" :checked="productSelected(row.product)" :aria-label="t('inventory::admin.stock_index.select_all_product_name', { product_name: row.product.product_name })"
                        @change="toggle(productIds(row.product), ($event.target as HTMLInputElement).checked)"
                    />
                    <span class="font-medium">{{ row.product.product_name }}</span>
                    <span class="text-xs text-slate-500">{{ row.product.product_code }} · {{ row.product.variants.length }} SKU<template v-if="row.product.tracked"> {{ t('inventory::admin.stock_index.sellable_sellable', { sellable: row.product.sellable }) }}</template></span>
                    <span v-if="!row.product.tracked" class="rounded-full bg-sky-50 px-2 py-0.5 text-xs text-sky-700" :title="t('inventory::admin.stock_index.product_always_sellable_stock_backfills')" data-untracked>{{ t('inventory::admin.stock_index.stock_not_tracked') }}</span>
                </div>
                <div class="font-mono text-xs text-slate-600">{{ row.sku }}<template v-if="row.options_label"> · {{ row.options_label }}</template><span v-if="row.status !== 'active'"> {{ t('inventory::admin.stock_index.discontinued') }}</span></div>
                <div v-for="column in extensions.columns" :key="column.key" class="text-xs text-slate-500" :data-extension-column="column.key">
                    <template v-if="extensions.values[row.id]?.[column.key] !== null && extensions.values[row.id]?.[column.key] !== undefined">{{ column.label }}: {{ extensions.values[row.id][column.key] }}</template>
                </div>
            </template>
            <template #cell-sellable="{ row }">
                <span v-if="!row.tracked" class="text-sky-700" :title="t('inventory::admin.stock_index.stock_not_tracked_always_sellable')">{{ t('inventory::admin.stock_index.unlimited') }}</span>
                <span v-else class="font-semibold" :class="row.sellable === 0 ? 'text-red-600' : row.sellable <= threshold ? 'text-amber-600' : 'text-emerald-700'">{{ row.sellable }}</span>
            </template>
            <template v-for="(location, index) in locations" :key="location.id" #[`cell-location-${index}`]="{ row }">
                <div class="flex items-center gap-1">
                    <input
                        v-if="editable(location)"
                        type="number" min="0" :value="edits[cellKey(location, row)] ?? row.levels[index].on_hand" :data-cell="`${row.index}-${index}`"
                        :class="[inputClass, 'py-1 sm:w-20 sm:shrink-0', edits[cellKey(location, row)] !== undefined ? 'border-indigo-500 bg-indigo-50' : '']"
                        :aria-label="t('inventory::admin.stock_index.stock_sku_code', { sku: row.sku, code: location.code })"
                        @input="onInput(location, row, index, ($event.target as HTMLInputElement).value)"
                        @keydown.enter="moveFocus($event, row.index, index)"
                        @focus="($event.target as HTMLInputElement).select()"
                    />
                    <span v-else class="w-20 font-semibold">{{ row.levels[index].on_hand }}</span>
                    <button v-if="editable(location)" type="button" class="px-1 text-slate-400 hover:text-slate-700 max-sm:min-h-11 max-sm:min-w-11" :title="t('inventory::admin.stock_index.add_subtract_safety_stock')" @click="openAdvanced(row, location)">⋯</button>
                </div>
                <div v-if="row.levels[index].reserved || row.levels[index].safety_stock" class="mt-1 text-xs text-slate-500">
                    {{ t('inventory::admin.stock_index.reserved_reserved_safety_safety_stock', { reserved: row.levels[index].reserved, safety_stock: row.levels[index].safety_stock }) }}
                </div>
            </template>
            <template #cell-actions="{ row }">
                <Link :href="`${urls.movements}?variant=${row.id}`" class="text-xs text-indigo-600 hover:underline">{{ t('inventory::admin.stock_index.history') }}</Link>
            </template>
        </DataTable>
    </div>
    <p class="mt-2 text-xs text-slate-500">{{ t('inventory::admin.stock_index.total_products_variants_skus', { total: pagination.total, variants: variantTotal }) }}</p>
    <Pagination :page="pagination" @change="(target) => visit(params({ page: target }))" @per-page-change="changePageSize" />

    <!-- Thanh dính đáy: thao tác hàng loạt (chỉ khi đã chọn, L111) và lưu ô đã sửa — chung một khối để không chồng nhau. -->
    <div class="sticky bottom-0 z-20 mt-3 space-y-2 empty:hidden">
        <div v-if="canAdjust && (selected.length || allMatching)" class="flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 bg-white/95 px-4 py-3 text-sm shadow-lg backdrop-blur" data-stock-bulkbar>
            <span class="font-medium" aria-live="polite">
                {{ allMatching ? t('inventory::admin.stock_index.all_selected_count_skus_matching', { selected_count: selectedCount }) : t('inventory::admin.stock_index.selected_count_skus_current_page', { selected_count: selectedCount }) }}
            </span>
            <button type="button" class="text-slate-500 underline-offset-2 hover:text-slate-900 hover:underline" data-bulk-clear @click="clearSelection">{{ t('inventory::admin.stock_index.deselect') }}</button>
            <button v-if="pageAllSelected && !allMatching && variantTotal > pageIds.length" type="button" class="text-indigo-700 underline" @click="allMatching = true">
                {{ t('inventory::admin.stock_index.select_all_variants_skus_matching', { variants: variantTotal }) }}
            </button>
            <div class="flex-[1_1_9rem] sm:w-52 sm:flex-none"><Select v-model="bulk.action" :options="bulkActions" :aria-label="t('inventory::admin.stock_index.bulk_actions')" /></div>
            <input v-if="bulk.action !== 'zero'" v-model.number="bulk.quantity" type="number" :class="[inputClass, 'max-w-24']" :placeholder="bulk.action === 'adjust' ? '+10 / -2' : t('inventory::admin.stock_index.quantity')" :aria-label="t('inventory::admin.stock_index.quantity')" />
            <span>{{ t('inventory::admin.stock_index.text') }}</span>
            <div class="flex-[1_1_9rem] sm:w-56 sm:flex-none"><Select v-model="bulk.location_id" :options="bulkLocationOptions" :aria-label="t('inventory::admin.stock_index.warehouse')" /></div>
            <div v-if="reduces(bulk)" class="flex-[1_1_9rem] sm:w-48 sm:flex-none"><Select v-model="bulk.cause" :options="causeOptions" :placeholder="t('inventory::admin.stock_index.cause_choose')" :aria-label="t('inventory::admin.stock_index.cause')" /></div>
            <input v-model="bulk.reason" :class="[inputClass, 'sm:w-56']" :placeholder="reasonRequired(bulk) ? t('inventory::admin.stock_index.reason_required') : t('inventory::admin.stock_index.reason_optional')" maxlength="255" :aria-label="t('inventory::admin.stock_index.reason')" />
            <button type="button" :class="primaryButton" :disabled="bulkProcessing || !bulk.location_id || bulkIncomplete" @click="applyBulk">{{ t('inventory::admin.stock_index.apply') }}</button>
            <ExtensionActions v-if="!allMatching" :actions="extensions.actions" :ids="selected" selection-description="SKU" />
        </div>

        <div v-if="dirty" class="flex flex-wrap items-center gap-2 rounded-lg border border-indigo-200 bg-white p-3 shadow-lg" data-stock-savebar>
            <span class="text-sm font-medium">{{ t('inventory::admin.stock_index.dirty_cells_edited', { dirty }) }}</span>
            <input v-model="reason" :class="[inputClass, 'max-w-xs']" :placeholder="t('inventory::admin.stock_index.reason_optional_november_stock_count')" maxlength="255" />
            <button type="button" :class="primaryButton" :disabled="saving" @click="save">{{ t('inventory::admin.stock_index.save') }}</button>
            <button type="button" :class="secondaryButton" @click="discard">{{ t('inventory::admin.stock_index.cancel') }}</button>
        </div>
    </div>

    <Offcanvas
        :open="advanced !== null"
        :title="t('inventory::admin.stock_index.actions')"
        :subtitle="advanced ? t('inventory::admin.stock_index.sku_location', { sku: advanced.sku, location: advanced.location }) : undefined"
        :dirty="(form.quantity !== 0 || form.reason !== '') && !form.processing"
        @update:open="(value) => !value && (advanced = null)"
    >
    <form id="stock-advanced-form" class="grid gap-3" data-stock-advanced @submit.prevent="submitAdvanced">
        <Select v-model="form.action" :options="advancedActions" :aria-label="t('inventory::admin.stock_index.actions')" />
        <input v-model.number="form.quantity" :class="inputClass" type="number" :placeholder="form.action === 'adjust' ? t('inventory::admin.stock_index.example_10_2') : t('inventory::admin.stock_index.quantity_held_back_not_sold')" />
        <Select v-if="reduces(form)" v-model="form.cause" :options="causeOptions" :placeholder="t('inventory::admin.stock_index.cause_choose')" :aria-label="t('inventory::admin.stock_index.cause')" />
        <input v-if="form.action === 'adjust'" v-model="form.reason" :class="inputClass" :placeholder="reasonRequired(form) ? t('inventory::admin.stock_index.reason_required') : t('inventory::admin.stock_index.reason_optional')" :aria-label="t('inventory::admin.stock_index.reason')" />
        <p v-for="(error, key) in form.errors" :key="key" class="text-sm text-red-600">{{ error }}</p>
    </form>
        <template #footer="{ close }">
            <button type="submit" form="stock-advanced-form" :class="primaryButton" :disabled="form.processing">{{ t('inventory::admin.stock_index.save') }}</button>
            <button type="button" :class="secondaryButton" @click="close">{{ t('inventory::admin.stock_index.cancel') }}</button>
        </template>
    </Offcanvas>
</template>
