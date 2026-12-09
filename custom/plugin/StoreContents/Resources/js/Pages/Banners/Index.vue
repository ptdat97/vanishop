<script setup lang="ts">
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import { primaryButton } from '@admin/styles';
import { Head, Link } from '@inertiajs/vue3';

interface Banner {
    id: number;
    subject_type: 'category' | 'brand' | 'collection';
    subject: string;
    title: string | null;
    active: boolean;
    thumb_url: string | null;
}

/** Banner đầu trang danh mục / thương hiệu / bộ sưu tập, hiện trước bộ lọc. */
defineProps<{ banners: Banner[]; urls: { index: string; create: string }; can: { manage: boolean } }>();

const typeLabel = (type: string): string => ({
    category: t('vani-store-contents::admin.banners_form.subject_category'),
    brand: t('vani-store-contents::admin.banners_form.subject_brand'),
    collection: t('vani-store-contents::admin.banners_form.subject_collection'),
}[type] ?? type);

const columns = [
    { key: 'thumb', label: '' },
    { key: 'type', label: t('vani-store-contents::admin.banners_index.type') },
    { key: 'subject', label: t('vani-store-contents::admin.banners_index.subject') },
    { key: 'title', label: t('vani-store-contents::admin.banners_index.title') },
    { key: 'active', label: t('vani-store-contents::admin.banners_index.status') },
];
</script>

<template>
    <Head :title="t('vani-store-contents::admin.banners_index.banners')" />
    <PageHeader :title="t('vani-store-contents::admin.banners_index.banners')" :subtitle="t('vani-store-contents::admin.banners_index.image_intro_text_top')">
        <Link v-if="can.manage" :href="urls.create" :class="primaryButton">{{ t('vani-store-contents::admin.banners_index.add_banner') }}</Link>
    </PageHeader>

    <DataTable :columns="columns" :rows="banners" :row-label="(banner) => banner.subject" :empty-text="t('vani-store-contents::admin.banners_index.no_banners_yet')">
        <template #cell-thumb="{ row }">
            <img v-if="row.thumb_url" :src="row.thumb_url" alt="" class="h-10 w-16 rounded object-cover" />
        </template>
        <template #cell-type="{ row }">{{ typeLabel(row.subject_type) }}</template>
        <template #cell-subject="{ row }">
            <Link :href="`${urls.index}/${row.id}`" class="font-medium text-red-700 hover:underline">{{ row.subject }}</Link>
        </template>
        <template #cell-title="{ row }">{{ row.title ?? '—' }}</template>
        <template #cell-active="{ row }">{{ row.active ? t('vani-store-contents::admin.banners_index.active') : t('vani-store-contents::admin.banners_index.off') }}</template>
    </DataTable>
</template>
