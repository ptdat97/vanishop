<script setup lang="ts">
import { t } from '@admin/i18n';
import { useListQuery } from '@admin/list';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { inputClass, primaryButton, secondaryButton } from '@admin/styles';
import type { ListPageProps } from '@admin/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface Row {
    id: number;
    name: string;
    slug: string;
    items_count: number;
    discount_percent: number;
    active: boolean;
    running: boolean;
    period: string[];
    edit_url: string;
    promotion_url: string | null;
}

/** Admin → Sản phẩm → Combo (vani.bundles): mỗi combo là một khuyến mãi tự đồng bộ ở Khuyến mãi. */
const props = defineProps<{
    filters: { q: string };
    pagination: ListPageProps;
    bundles: Row[];
    bundleUrls: { create: string; storefront: string };
    can: { manage: boolean };
}>();

const q = ref(props.filters.q);
const page = usePage();
const list = useListQuery(() => page.url.split('?')[0]);
const search = (target = 1, perPage = props.pagination.per_page): void => list.visit({ q: q.value.trim(), page: target, per_page: perPage });

const columns = computed(() => [
    { key: 'name', label: t('vani-bundles::admin.index.bundle'), class: 'font-medium' },
    { key: 'items_count', label: t('vani-bundles::admin.index.products'), align: 'right' as const },
    { key: 'discount_percent', label: t('vani-bundles::admin.index.discount'), align: 'right' as const },
    { key: 'status', label: t('vani-bundles::admin.index.status') },
]);
</script>

<template>
    <div>
        <Head :title="t('vani-bundles::admin.index.title')" />
        <PageHeader :title="t('vani-bundles::admin.index.title')" :subtitle="t('vani-bundles::admin.index.subtitle')">
            <a :href="bundleUrls.storefront" :class="secondaryButton">{{ t('vani-bundles::admin.index.view_page') }}</a>
            <Link v-if="can.manage" :href="bundleUrls.create" :class="primaryButton">{{ t('vani-bundles::admin.index.add') }}</Link>
        </PageHeader>
        <form class="mb-4 max-w-sm" role="search" @submit.prevent="search()">
            <input v-model="q" type="search" :class="inputClass" :placeholder="t('vani-bundles::admin.index.search')" :aria-label="t('vani-bundles::admin.index.search')" />
        </form>
        <DataTable :list="list" :columns="columns" :rows="bundles" :row-label="(row) => row.name" :row-url="(row) => row.edit_url" :empty-text="t('vani-bundles::admin.index.empty')">
            <template #cell-name="{ row }">
                <span class="font-medium">{{ row.name }}</span>
                <div class="text-xs text-slate-400">{{ row.period.join(' → ') }}</div>
            </template>
            <template #cell-discount_percent="{ row }">{{ row.discount_percent }}%</template>
            <template #cell-status="{ row }">
                <StatusBadge :label="row.running ? t('vani-bundles::admin.index.running') : row.active ? t('vani-bundles::admin.index.outside_period') : t('vani-bundles::admin.index.off')" :tone="row.running ? 'success' : 'neutral'" />
                <Link v-if="row.promotion_url" :href="row.promotion_url" class="ms-2 text-xs text-indigo-600 hover:underline">{{ t('vani-bundles::admin.index.promotion') }}</Link>
            </template>
        </DataTable>
        <Pagination :page="pagination" @change="search" @per-page-change="(size) => search(1, size)" />
    </div>
</template>
