<script setup lang="ts">
import AdminButton from '@admin/Components/AdminButton.vue';
import type { ExtensionLink } from '@admin/types';
import { Link } from '@inertiajs/vue3';

/** Nút liên kết của plugin ở đầu trang sửa (`AdminScreen::links`), mở màn hình riêng của plugin cho bản ghi. */
defineProps<{ links: ExtensionLink[] }>();
</script>

<template>
    <AdminButton v-for="link in links" :key="link.key" as-child>
        <Link :href="link.url" :data-extension-link="link.key">{{ link.label }}</Link>
    </AdminButton>
</template>
