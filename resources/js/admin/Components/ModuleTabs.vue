<script setup lang="ts">
import { t } from '@admin/i18n';
import { Link } from '@inertiajs/vue3';
import type { NavigationTab } from '../types';

/** Thanh tab trang con của mục menu đang mở (khai báo ở server: `AdminNavigation::tab()`); layout tự vẽ khi có ≥ 2 tab. */
defineProps<{ tabs: NavigationTab[] }>();
</script>

<template>
    <nav class="mb-5 flex gap-1 overflow-x-auto border-b border-slate-200 text-sm" :aria-label="t('shared::admin.layout.sections')" data-module-tabs>
        <Link
            v-for="tab in tabs"
            :key="tab.key"
            :href="tab.url"
            class="shrink-0 border-b-2 px-3 py-2 whitespace-nowrap"
            :class="tab.current ? 'border-indigo-600 font-medium text-indigo-700 no-underline' : 'border-transparent text-slate-500 hover:text-slate-800'"
            :aria-current="tab.current ? 'page' : undefined"
            :data-module-tab="tab.key"
        >
            {{ tab.label }}
        </Link>
    </nav>
</template>
