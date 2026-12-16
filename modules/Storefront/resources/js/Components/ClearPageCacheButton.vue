<script setup lang="ts">
import { confirmAction } from '@admin/confirm';
import { t } from '@admin/i18n';
import { secondaryButton } from '@admin/styles';
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

/** Nút "Xoá cache trang" (ADR-051) ở đầu các màn hình Admin → Giao diện. */
const base = window.location.pathname.replace(/\/(builder|menus|theme-settings)(\/.*)?$/, '');
const clearing = ref(false);

async function clearPageCache(): Promise<void> {
    const confirmed = await confirmAction({
        title: t('storefront::admin.design_tabs.clear_page_cache_confirm'),
        message: t('storefront::admin.design_tabs.clear_page_cache_message'),
        confirmLabel: t('storefront::admin.design_tabs.clear_page_cache'),
    });
    if (confirmed === false || clearing.value) return;

    clearing.value = true;
    router.post(`${base}/page-cache/clear`, {}, { preserveScroll: true, onFinish: () => (clearing.value = false) });
}
</script>

<template>
    <button type="button" :class="secondaryButton" :disabled="clearing" data-testid="clear-page-cache" @click="clearPageCache">
        {{ t('storefront::admin.design_tabs.clear_page_cache') }}
    </button>
</template>
