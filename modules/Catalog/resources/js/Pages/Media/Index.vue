<script setup lang="ts">
import { t } from '@admin/i18n';
import MediaManager from '@admin/Components/Media/MediaManager.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import { Head } from '@inertiajs/vue3';

defineProps<{ libraryUrl: string; canManage: boolean }>();
</script>

<template>
    <Head :title="t('catalog::admin.media_index.media_library')" />
    <PageHeader
        :title="t('catalog::admin.media_index.media_library')"
        :subtitle="t('catalog::admin.media_index.images_shared_products_categories_content')"
    >
    </PageHeader>
    <div class="h-[calc(100vh-12rem)] min-h-[32rem]">
        <MediaManager :library-url="libraryUrl" />
    </div>
</template>
