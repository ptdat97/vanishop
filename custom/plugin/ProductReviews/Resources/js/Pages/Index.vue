<script setup lang="ts">
import { t } from '@admin/i18n';
import { useListQuery } from '@admin/list';
import { filterChips } from '@admin/listFilters';
import AdminButton from '@admin/Components/AdminButton.vue';
import DataTable from '@admin/Components/DataTable.vue';
import DateInput from '@admin/Components/DateInput.vue';
import Icon from '@admin/Components/Icon.vue';
import ListFilterBar from '@admin/Components/ListFilterBar.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import Select from '@admin/Components/Select.vue';
import StatusTabs, { type StatusTab } from '@admin/Components/StatusTabs.vue';
import { inputClass } from '@admin/styles';
import type { ListPageProps } from '@admin/types';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

type FilterKey = 'status' | 'q' | 'rating' | 'photos' | 'from' | 'to';

interface Row {
    id: number;
    product: string;
    variant: string | null;
    rating: number;
    title: string | null;
    body: string;
    author: string;
    photos: number;
    replied: boolean;
    created_at: string;
    url: string;
}

/** Admin → Đánh giá (vani.product-reviews): duyệt theo hàng đợi, mở từng đánh giá để trả lời, từ chối, ẩn. */
const props = defineProps<{
    filters: Record<FilterKey, string>;
    tabs: StatusTab[];
    pagination: ListPageProps;
    rows: Row[];
    approveUrl: string | null;
}>();

const filters = reactive({ ...props.filters });
const selected = ref<number[]>([]);
const page = usePage();
const list = useListQuery(() => page.url.split('?')[0], { keep: ['status'] });
const search = (target = 1, perPage = props.pagination.per_page): void => list.visit({ ...filters, q: filters.q.trim(), page: target, per_page: perPage });
const openTab = (status: string): void => {
    filters.status = status;
    search();
};
const ratings = computed(() => [
    ...[5, 4, 3, 2, 1].map((count) => ({ value: String(count), label: t('vani-product-reviews::admin.stars', { count }) })),
    { value: 'low', label: t('vani-product-reviews::admin.index.low') },
]);
const withPhotos = computed({ get: () => filters.photos === '1', set: (value: boolean) => (filters.photos = value ? '1' : '') });
const chips = computed(() =>
    filterChips([
        { key: 'q', label: t('shared::admin.list_filter_bar.search'), value: props.filters.q },
        { key: 'rating', label: t('vani-product-reviews::admin.index.rating'), value: props.filters.rating, options: ratings.value },
        { key: 'photos', label: t('vani-product-reviews::admin.index.photos'), value: props.filters.photos, options: [{ value: '1', label: '✓' }] },
        { key: 'from', label: t('vani-product-reviews::admin.index.from'), value: props.filters.from },
        { key: 'to', label: t('vani-product-reviews::admin.index.to'), value: props.filters.to },
    ]),
);
function removeFilter(key: string): void {
    filters[key as FilterKey] = '';
    search();
}
function approve(ids: number[]): void {
    if (props.approveUrl) {
        router.post(props.approveUrl, { ids }, { preserveScroll: true, onSuccess: () => (selected.value = []) });
    }
}

const columns = computed(() => [
    { key: 'product', label: t('vani-product-reviews::admin.index.product'), class: 'font-medium' },
    { key: 'rating', label: t('vani-product-reviews::admin.index.rating') },
    { key: 'review', label: t('vani-product-reviews::admin.index.review') },
    { key: 'author', label: t('vani-product-reviews::admin.index.author') },
    { key: 'created_at', label: t('vani-product-reviews::admin.index.created_at') },
]);
</script>

<template>
    <div>
        <Head :title="t('vani-product-reviews::admin.index.title')" />
        <PageHeader :title="t('vani-product-reviews::admin.index.title')" :subtitle="t('vani-product-reviews::admin.index.subtitle')" />
        <StatusTabs :tabs="tabs" :active="props.filters.status" :label="t('vani-product-reviews::admin.index.status')" @select="openTab" />
        <ListFilterBar :list="list" :chips="chips" role="search" @submit="search()" @remove="removeFilter">
            <input v-model="filters.q" type="search" :class="[inputClass, 'w-full sm:w-64']" :placeholder="t('vani-product-reviews::admin.index.search')" :aria-label="t('vani-product-reviews::admin.index.search')" />
            <div class="w-full sm:w-40"><Select v-model="filters.rating" :options="ratings" :empty-label="t('vani-product-reviews::admin.index.all_ratings')" :aria-label="t('vani-product-reviews::admin.index.rating')" @change="search()" /></div>
            <div class="w-full sm:w-40"><DateInput v-model="filters.from" :aria-label="t('vani-product-reviews::admin.index.from')" /></div>
            <div class="w-full sm:w-40"><DateInput v-model="filters.to" :aria-label="t('vani-product-reviews::admin.index.to')" /></div>
            <label class="flex items-center gap-2 text-sm"><input v-model="withPhotos" type="checkbox" @change="search()" />{{ t('vani-product-reviews::admin.index.photos') }}</label>
        </ListFilterBar>
        <DataTable v-model:selected="selected" :columns="columns" :rows="rows" :list="list" :selectable="approveUrl !== null" :row-label="(row) => row.product" :row-url="(row) => row.url" :empty-text="t('vani-product-reviews::admin.index.empty')">
            <template #cell-product="{ row }">
                <span class="font-medium">{{ row.product }}</span>
                <div v-if="row.variant" class="text-xs text-slate-500">{{ row.variant }}</div>
            </template>
            <template #cell-rating="{ row }"><span class="inline-flex items-center gap-1" :class="row.rating <= 2 ? 'text-red-700' : ''">{{ row.rating }}<Icon name="star" class="size-3.5 fill-current" /></span></template>
            <template #cell-review="{ row }">
                <div v-if="row.title" class="font-medium">{{ row.title }}</div>
                <p class="line-clamp-2 max-w-md">{{ row.body }}</p>
                <div v-if="row.photos || row.replied" class="text-xs text-slate-500">
                    <span v-if="row.photos">{{ t('vani-product-reviews::admin.index.photos') }}: {{ row.photos }}</span>
                    <span v-if="row.photos && row.replied"> · </span>
                    <span v-if="row.replied">{{ t('vani-product-reviews::admin.index.replied') }}</span>
                </div>
            </template>
            <template #bulk="{ selected: ids }">
                <AdminButton variant="primary" @click="approve(ids)">{{ t('vani-product-reviews::admin.index.approve') }}</AdminButton>
            </template>
        </DataTable>
        <Pagination :page="pagination" @change="search" @per-page-change="(size) => search(1, size)" />
    </div>
</template>
