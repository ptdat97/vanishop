<script setup lang="ts">
import AdminPanel from '@admin/Components/AdminPanel.vue';
import { t } from '@admin/i18n';
import { Deferred } from '@inertiajs/vue3';
import InsightView from './InsightView.vue';
import type { InsightData } from './types';

/**
 * Hàng thẻ số liệu trên trang chi tiết (sản phẩm, khách…): prop Inertia tải sau (`Inertia::defer`) tên `prop`, hiện khung
 * xám trong lúc chờ; rỗng thì không vẽ gì (kể cả khoảng cách dưới). Thẻ `metric` hẹp, biểu đồ chiếm cả hàng.
 */
withDefaults(defineProps<{ items?: InsightData[]; prop?: string; placeholders?: number }>(), { items: undefined, prop: 'insights', placeholders: 2 });
</script>

<template>
    <Deferred :data="prop">
        <template #fallback>
            <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4" role="status" :aria-label="t('shared::admin.insights.loading')" data-insights-loading>
                <div v-for="index in placeholders" :key="index" class="h-32 animate-pulse rounded-lg border border-slate-200 bg-white p-4">
                    <div class="h-3 w-1/2 rounded bg-slate-100" />
                    <div class="mt-4 h-7 w-1/3 rounded bg-slate-100" />
                    <div class="mt-5 h-8 rounded bg-slate-100" />
                </div>
            </div>
        </template>
        <div v-if="items?.length" class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4" data-insights>
            <AdminPanel v-for="(item, index) in items" :key="index" as="section" class="p-4" :class="item.kind === 'metric' ? '' : 'sm:col-span-2 lg:col-span-4'">
                <h2 class="mb-2 text-sm font-medium text-slate-500">{{ item.label }}</h2>
                <InsightView :data="item" />
            </AdminPanel>
        </div>
    </Deferred>
</template>
