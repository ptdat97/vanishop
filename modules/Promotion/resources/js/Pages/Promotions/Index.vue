<script setup lang="ts">
import { t } from '@admin/i18n';
import { useListQuery, type ListSortState } from '@admin/list';
import DataTable from '@admin/Components/DataTable.vue';
import ExtensionActions from '@admin/Components/Extensions/ExtensionActions.vue';
import ExtensionFilters from '@admin/Components/Extensions/ExtensionFilters.vue';
import ExtensionTools from '@admin/Components/Extensions/ExtensionTools.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { useMoney } from '@admin/money';
import { inputClass, primaryButton, secondaryButton } from '@admin/styles';
import type { ExtensionList } from '@admin/types';
import { Head, Link } from '@inertiajs/vue3';
import { reactive, ref, watch } from 'vue';
import type { PromotionLabels } from '../../labels';

const props = defineProps<{
    baseUrl: string;
    labels: PromotionLabels;
    promotions: Array<{
        id: number;
        name: string;
        managed: boolean;
        edit_url: string;
        status: string;
        running: boolean;
        action_type: string;
        action_label: string | null;
        action_config: Record<string, unknown>;
        requires_voucher: boolean;
        stacking: string;
        priority: number;
        usage_count: number;
        usage_limit: number | null;
        vouchers_count: number;
        starts_at: string | null;
        ends_at: string | null;
    }>;
    canManage: boolean;
    campaignsUrl: string;
    sort: ListSortState | null;
    filters: { q: string };
    pagination: { page: number; last_page: number; from: number | null; to: number | null; total: number; per_page: number };
    /** Cột/lọc/thao tác hàng loạt/công cụ của plugin (EP v3 X1). */
    extensions: ExtensionList;
}>();
const ext = reactive<Record<string, string>>({ ...props.extensions.filterValues });
const selected = ref<number[]>([]);
const list = useListQuery(() => props.baseUrl);
const q = ref(props.filters.q);
const perPageOptions = [30, 50, 100];
const reload = (page = 1, pageSize = props.pagination.per_page, sort = props.sort): void =>
    list.visit({ q: q.value, ext: { ...ext }, ...list.sortQuery(sort), page, per_page: pageSize });
watch(ext, () => reload());

const money = useMoney();
const columns = [
    { key: 'name', label: t('promotion::admin.promotions_index.promotion'), sortable: true },
    { key: 'action', label: t('promotion::admin.promotions_index.reduce') },
    { key: 'period', label: t('promotion::admin.promotions_index.active_period'), class: 'text-xs', sortable: true },
    { key: 'usage', label: t('promotion::admin.promotions_index.used'), sortable: true },
    { key: 'vouchers', label: 'Voucher' },
];

function describe(type: string, label: string | null, config: Record<string, unknown>): string {
    if (type === 'percent_off_product' || type === 'percent_off_order') {
        const discount = t('promotion::admin.promotions_index.basis_points_off', { basis_points: Number(config.basis_points ?? 0) / 100 });
        return label ? `${label} · ${discount}` : discount;
    }
    if (type === 'amount_off' || type === 'amount_off_product' || type === 'amount_off_order') {
        const discount = t('promotion::admin.promotions_index.amount_off', { amount: money(Number(config.amount ?? 0)) });
        return type !== 'amount_off' && label ? `${label} · ${discount}` : discount;
    }
    return label ?? type;
}

/** Mở dòng: khuyến mãi do plugin quản lý → màn hình sửa của plugin (plugin tự kiểm quyền); còn lại cần quyền sửa khuyến mãi. */
function promotionUrl(promotion: { managed: boolean; edit_url: string }): string | null {
    return props.canManage || promotion.managed ? promotion.edit_url : null;
}
</script>

<template>
    <Head :title="t('promotion::admin.promotions_index.promotion')" />
    <p class="mb-2 text-sm text-slate-500">{{ t('promotion::admin.promotions_index.promotion') }}</p>
    <PageHeader :title="t('promotion::admin.promotions_index.promotion')" :subtitle="t('promotion::admin.promotions_index.higher_priority_evaluated_first_exclusive')">
        <Link :href="campaignsUrl" :class="secondaryButton">{{ t('promotion::admin.promotions_index.campaigns') }}</Link>
        <Link v-if="canManage" :href="`${baseUrl}/create`" :class="primaryButton">{{ t('promotion::admin.promotions_index.add_promotion') }}</Link>
    </PageHeader>
    <ExtensionTools :tools="extensions.tools ?? []" />
    <form class="mb-3 flex flex-wrap items-center gap-2" @submit.prevent="reload()">
        <div class="w-72">
            <input v-model="q" type="search" :class="inputClass" :placeholder="t('promotion::admin.promotions_index.name_or_voucher_code')" :aria-label="t('promotion::admin.promotions_index.search_promotions')" />
        </div>
        <button type="submit" :class="secondaryButton">{{ t('promotion::admin.promotions_index.search') }}</button>
    </form>
    <div v-if="extensions.filters.length || extensions.actions.length" class="mb-2 flex flex-wrap items-center gap-2 text-sm">
        <ExtensionFilters v-model="ext" :filters="extensions.filters" />
        <template v-if="extensions.actions.length">
            <span class="text-slate-500">{{ t('promotion::admin.promotions_index.count_selected', { count: selected.length }) }}</span>
            <ExtensionActions :actions="extensions.actions" :ids="selected" :selection-description="t('promotion::admin.promotions_index.promotions')" />
        </template>
    </div>
    <DataTable v-model:selected="selected" :sort="sort" :loading="list.loading.value" @sort="(next) => reload(1, pagination.per_page, next)" :extensions="extensions" :columns="columns" :rows="promotions" :row-label="(promotion) => promotion.name" :row-url="promotionUrl" :empty-text="filters.q ? t('promotion::admin.promotions_index.no_matching_promotions') : t('promotion::admin.promotions_index.no_promotions_yet')">
        <template #cell-name="{ row }">
            <div class="font-medium">{{ row.name }}</div>
            <div class="mt-1 flex flex-wrap items-center gap-1 text-xs text-slate-400">
                <StatusBadge v-if="row.managed" :label="t('promotion::admin.promotions_index.managed')" tone="info" />
                <StatusBadge :label="row.running ? t('promotion::admin.promotions_index.running') : row.status === 'active' ? t('promotion::admin.promotions_index.outside_period') : (labels.promotion_status[row.status] ?? row.status)" :tone="row.running ? 'success' : 'neutral'" />
                {{ row.stacking === 'exclusive' ? t('promotion::admin.promotions_index.exclusive') : t('promotion::admin.promotions_index.stackable') }} · {{ t('promotion::admin.promotions_index.priority_value', { priority: row.priority }) }}
            </div>
        </template>
        <template #cell-action="{ row }">{{ describe(row.action_type, row.action_label, row.action_config) }}</template>
        <template #cell-period="{ row }">{{ row.starts_at ?? '—' }} → {{ row.ends_at ?? '—' }}</template>
        <template #cell-usage="{ row }">{{ row.usage_count }}<span v-if="row.usage_limit"> / {{ row.usage_limit }}</span></template>
        <template #cell-vouchers="{ row }">{{ row.requires_voucher ? row.vouchers_count : t('promotion::admin.promotions_index.automatic') }}</template>
    </DataTable>
    <Pagination :current="pagination.page" :last="pagination.last_page" :from="pagination.from" :to="pagination.to" :total="pagination.total" :per-page="pagination.per_page" :per-page-options="perPageOptions" @change="reload($event)" @per-page-change="reload(1, $event)" />
</template>
