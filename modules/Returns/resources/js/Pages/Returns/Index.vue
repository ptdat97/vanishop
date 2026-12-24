<script setup lang="ts">
import type { SkippedItem } from '@admin/bulkResult';
import { t } from '@admin/i18n';
import { HttpError, postJson } from '@admin/http';
import { useListQuery, type ListSortState } from '@admin/list';
import { labelOptions } from '@admin/options';
import DataTable from '@admin/Components/DataTable.vue';
import StatusTabs, { type StatusTab } from '@admin/Components/StatusTabs.vue';
import Offcanvas from '@admin/Components/Offcanvas.vue';
import ExtensionActions from '@admin/Components/Extensions/ExtensionActions.vue';
import ExtensionFilters from '@admin/Components/Extensions/ExtensionFilters.vue';
import ExtensionTools from '@admin/Components/Extensions/ExtensionTools.vue';
import MoneyText from '@admin/Components/MoneyText.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import Select from '@admin/Components/Select.vue';
import SkippedItems from '@admin/Components/SkippedItems.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { inputClass, primaryButton, secondaryButton } from '@admin/styles';
import type { ExtensionAction, ExtensionList, ListPageProps } from '@admin/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { type ReturnLabels, returnStatusTone } from '../../labels';

type ReceivePreview = {
    returns: Array<{ id: number; number: string; url: string; lines: Array<{ id: number; sku: string | null; name: string | null; quantity: number }> }>;
    skipped: number;
    skipped_items: SkippedItem[];
};

const props = defineProps<{
    baseUrl: string;
    labels: ReturnLabels;
    status: string;
    search: string;
    statuses: string[];
    counts: Record<string, number>;
    /** Trạng thái chờ nhân viên xử lý: số đếm tô nổi trên tab. */
    needsAction: string[];
    /** Thao tác hàng loạt (0.3.102): Duyệt, Đã nhận hàng. */
    actions: ExtensionAction[];
    /** Cột/lọc/thao tác hàng loạt/công cụ của plugin (EP v3 X1). */
    extensions: ExtensionList;
    returns: Array<{ id: number; number: string; status: string; reason_code: string; refund_amount: number; currency: string; source: string; order_number: string | null; order_url: string; created_at: string | null }>;
    pagination: ListPageProps;
    sort: ListSortState | null;
}>();

const selected = ref<number[]>([]);
const search = ref(props.search);
const ext = reactive<Record<string, string>>({ ...props.extensions.filterValues });
const allActions = computed(() => [...props.actions, ...props.extensions.actions]);
const bulk = computed(() => ({ ...props.extensions, actions: allActions.value }));
const receiveOpen = ref(false);
const receiveLoading = ref(false);
const receiveError = ref('');
const receivePreview = ref<ReceivePreview | null>(null);
const receiveUrl = ref('');
const receiveForm = useForm({ ids: [] as number[], conditions: {} as Record<number, string> });
const canReceiveBatch = computed(() => receiveForm.ids.length > 0
    && receivePreview.value?.returns.every((item) => item.lines.every((line) => Boolean(receiveForm.conditions[line.id]))));

async function openReceive(action: ExtensionAction): Promise<void> {
    if (!action.preview_url || selected.value.length === 0 || receiveLoading.value || receiveForm.processing) return;

    receiveForm.resetAndClearErrors();
    receiveUrl.value = action.url;
    receivePreview.value = null;
    receiveError.value = '';
    receiveLoading.value = true;
    receiveOpen.value = true;
    try {
        const preview = await postJson<ReceivePreview>(action.preview_url, { ids: [...selected.value] });
        receiveForm.ids = preview.returns.map((item) => item.id);
        receiveForm.conditions = Object.fromEntries(preview.returns.flatMap((item) => item.lines.map((line) => [line.id, ''])));
        receivePreview.value = preview;
    } catch (error) {
        receiveError.value = error instanceof HttpError ? error.message : t('returns::admin.bulk_receive.load_failed');
    } finally {
        receiveLoading.value = false;
    }
}

function receiveBatch(): void {
    if (!canReceiveBatch.value || receiveForm.processing) return;

    receiveForm.post(receiveUrl.value, {
        preserveScroll: true,
        onSuccess: () => {
            receiveOpen.value = false;
            selected.value = [];
        },
    });
}

const columns = [
    { key: 'number', label: t('returns::admin.returns_index.request'), sortable: true },
    { key: 'order_number', label: t('returns::admin.returns_index.order'), class: 'font-mono' },
    { key: 'reason_code', label: t('returns::admin.returns_index.reason') },
    { key: 'refund_amount', label: t('returns::admin.returns_index.refund'), sortable: true },
    { key: 'status', label: t('returns::admin.returns_index.status') },
];

const list = useListQuery(() => props.baseUrl, { keep: ['status'] });
const statusTabs = computed<StatusTab[]>(() => [
    { key: '', label: t('returns::admin.returns_index.all'), count: Object.values(props.counts).reduce((sum, count) => sum + count, 0) },
    ...props.statuses.map((value) => ({ key: value, label: props.labels.return_status[value] ?? value, count: props.counts[value] ?? 0, needsAction: props.needsAction.includes(value) })),
]);
function filter(status: string, page?: number, perPage = props.pagination.per_page, sort = props.sort): void {
    list.visit({ status, q: search.value.trim(), ext: { ...ext }, ...list.sortQuery(sort), page, per_page: perPage });
}

function goToPage(page: number): void {
    filter(props.status, page);
}

function changePageSize(perPage: number): void {
    filter(props.status, undefined, perPage);
}
</script>

<template>
    <div>
        <Head :title="t('returns::admin.returns_index.return_exchange')" />
        <PageHeader :title="t('returns::admin.returns_index.return_exchange_requests')" :subtitle="t('returns::admin.returns_index.refunds_calculated_from_line_totals')">
        </PageHeader>

        <StatusTabs :tabs="statusTabs" :active="status" :label="t('returns::admin.returns_index.status_tabs')" @select="filter" />

        <form class="mb-3 flex max-w-md gap-2" @submit.prevent="filter(status)">
            <input v-model="search" :class="inputClass" type="search" :placeholder="t('returns::admin.returns_index.request_number_order_number')" :aria-label="t('returns::admin.returns_index.search_return_exchange_requests')" />
            <ExtensionFilters v-model="ext" :filters="extensions.filters" />
            <button type="submit" :class="secondaryButton">{{ t('returns::admin.returns_index.search') }}</button>
        </form>

        <ExtensionTools :tools="extensions.tools ?? []" />
        <Offcanvas v-model:open="receiveOpen" :title="t('returns::admin.bulk_receive.title')">
            <p v-if="receiveLoading" role="status" class="text-sm text-slate-500">{{ t('returns::admin.bulk_receive.loading') }}</p>
            <p v-else-if="receiveError" role="alert" class="text-sm text-red-600">{{ receiveError }}</p>
            <form v-else-if="receivePreview" id="mixed-return-receive-form" class="space-y-4" data-mixed-return-receive @submit.prevent="receiveBatch">
                <template v-if="receivePreview.skipped">
                    <p class="text-sm text-slate-600">{{ t('returns::admin.bulk_receive.skipped', { count: receivePreview.skipped }) }}</p>
                    <SkippedItems :items="receivePreview.skipped_items" />
                </template>
                <p v-if="!receivePreview.returns.length" class="text-sm text-slate-600">{{ t('returns::admin.bulk_receive.no_eligible') }}</p>
                <fieldset v-for="item in receivePreview.returns" :key="item.id" class="space-y-3 rounded-md border border-slate-200 p-3" :disabled="receiveForm.processing">
                    <legend class="px-1 text-sm font-semibold text-slate-700">
                        <Link :href="item.url" class="text-indigo-600 hover:underline">{{ item.number }}</Link>
                    </legend>
                    <div v-for="line in item.lines" :key="line.id" class="grid gap-1 sm:grid-cols-2 sm:items-center">
                        <label :for="`return-condition-${line.id}`" class="text-sm text-slate-700">
                            <span v-if="line.name" class="block font-medium">{{ line.name }}</span>
                            {{ line.sku ?? t('returns::admin.bulk_receive.line', { id: line.id }) }} × {{ line.quantity }}
                        </label>
                        <Select :id="`return-condition-${line.id}`" v-model="receiveForm.conditions[line.id]" :options="labelOptions(labels.condition).filter((option) => option.value !== 'partial')" :placeholder="t('returns::admin.bulk_receive.choose_condition')" :disabled="receiveForm.processing" />
                    </div>
                </fieldset>
                <p v-for="(error, field) in receiveForm.errors" :key="field" role="alert" class="text-sm text-red-600">{{ error }}</p>
            </form>
            <template v-if="receivePreview?.returns.length && !receiveLoading && !receiveError" #footer>
                <button type="submit" form="mixed-return-receive-form" :class="primaryButton" :disabled="!canReceiveBatch || receiveForm.processing">{{ t('returns::admin.returns_show.confirm_goods_received') }}</button>
            </template>
        </Offcanvas>
        <DataTable v-model:selected="selected" :columns="columns" :rows="returns" :sort="sort" :list="list" @sort="(next) => filter(props.status, 1, pagination.per_page, next)" :extensions="bulk" :row-label="(item) => item.number" :row-url="(item) => `${baseUrl}/${item.id}`" :empty-text="t('returns::admin.returns_index.no_requests_yet')">
            <template v-if="allActions.length" #bulk>
                <ExtensionActions :actions="allActions" :ids="selected">
                    <template #action-receive_mixed="{ action }">
                        <button type="button" :class="secondaryButton" :disabled="selected.length === 0 || receiveLoading || receiveForm.processing" data-extension-action="receive_mixed" @click="openReceive(action)">
                            {{ action.label }}
                        </button>
                    </template>
                </ExtensionActions>
            </template>
            <template #cell-number="{ row }">
                <span class="font-mono">{{ row.number }}</span>
                <div class="text-xs text-slate-400">{{ row.created_at }} · {{ row.source === 'customer' ? t('returns::admin.returns_index.sent_customer') : t('returns::admin.returns_index.created_staff') }}</div>
            </template>
            <template #cell-order_number="{ row }">
                <Link :href="row.order_url" class="text-indigo-600 hover:underline">{{ row.order_number ?? '—' }}</Link>
            </template>
            <template #cell-reason_code="{ row }">{{ labels.reason[row.reason_code] ?? row.reason_code }}</template>
            <template #cell-refund_amount="{ row }"><MoneyText :amount="row.refund_amount" :currency="row.currency" /></template>
            <template #cell-status="{ row }"><StatusBadge :label="labels.return_status[row.status] ?? row.status" :tone="returnStatusTone(row.status)" /></template>
        </DataTable>
        <Pagination :page="pagination" @change="goToPage" @per-page-change="changePageSize" />
    </div>
</template>
