<script setup lang="ts">
import { t } from '@admin/i18n';
import { useListQuery } from '@admin/list';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import type { ListPageProps } from '@admin/types';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { inputClass, primaryButton } from '@admin/styles';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';

interface Row {
    id: number;
    name: string | null;
    slug: string;
    images_count: number;
    active: boolean;
    position: number;
    cover_url: string | null;
}

/** Admin → Nội dung → Lookbook (vani.lookbook): danh sách, tìm theo tên/đường dẫn. */
const props = defineProps<{
    search: string;
    lookbooks: Row[];
    pagination: ListPageProps;
    urls: { index: string; create: string };
    can: { manage: boolean };
}>();

const q = ref(props.search);
const list = useListQuery(() => props.urls.index);
const columns = [
    { key: 'cover', label: '', class: 'w-16' },
    { key: 'name', label: 'Lookbook', class: 'font-medium' },
    { key: 'images_count', label: t('vani-lookbook::admin.index.photos'), align: 'right' as const },
    { key: 'position', label: t('vani-lookbook::admin.index.order'), align: 'right' as const },
    { key: 'active', label: t('vani-lookbook::admin.index.status') },
];

function search(page = 1, pageSize = props.pagination.per_page): void {
    list.visit({ q: q.value, page, per_page: pageSize });
}

function changePageSize(pageSize: number): void {
    search(1, pageSize);
}
</script>

<template>
    <Head title="Lookbook" />
    <PageHeader title="Lookbook" :subtitle="t('vani-lookbook::admin.index.seasonal_themed_photo_sets_lookbook')">
        <Link v-if="can.manage" :href="urls.create" :class="primaryButton">{{ t('vani-lookbook::admin.index.add_lookbook') }}</Link>
    </PageHeader>
    <form class="mb-4 max-w-sm" @submit.prevent="search()">
        <input v-model="q" :class="inputClass" :placeholder="t('vani-lookbook::admin.index.search_name_path')" :aria-label="t('vani-lookbook::admin.index.search_lookbooks')" />
    </form>
    <DataTable :columns="columns" :rows="lookbooks" :list="list" :row-label="(row) => row.name ?? row.slug" :row-url="(row) => `${urls.index}/${row.id}`" :empty-text="t('vani-lookbook::admin.index.no_lookbooks_yet')">
        <template #cell-cover="{ row }"><img v-if="row.cover_url" :src="row.cover_url" alt="" class="h-12 w-12 rounded object-cover" /></template>
        <template #cell-name="{ row }">
            <span class="font-medium">{{ row.name ?? row.slug }}</span>
            <div class="text-xs text-slate-400">/lookbook/{{ row.slug }}</div>
        </template>
        <template #cell-active="{ row }"><StatusBadge :label="row.active ? t('vani-lookbook::admin.index.active') : t('vani-lookbook::admin.index.off')" :tone="row.active ? 'success' : 'neutral'" /></template>
    </DataTable>
    <Pagination :page="pagination" @change="search" @per-page-change="changePageSize" />
</template>
