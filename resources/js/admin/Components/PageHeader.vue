<script setup lang="ts">
import { t } from '@admin/i18n';
import { actionFocusClass } from '@admin/styles';
import { Link } from '@inertiajs/vue3';

/**
 * Đầu trang Admin. Trang chi tiết/tạo/sửa truyền `backUrl` (mũi tên quay lại danh sách cạnh tiêu đề) và đặt badge trạng thái
 * ở slot `badges`; slot mặc định chỉ chứa thao tác (Lưu, In, Huỷ phiếu…), không chứa nút điều hướng.
 */
defineProps<{
    title: string;
    subtitle?: string;
    backUrl?: string;
}>();
</script>

<template>
    <div
        class="mb-5 flex flex-wrap items-end justify-between gap-x-6 gap-y-3 border-b border-slate-200 pb-4"
        data-page-header
    >
        <header class="flex min-w-0 flex-[1_1_12rem] items-start gap-3" data-page-info>
            <Link
                v-if="backUrl"
                :href="backUrl"
                :class="actionFocusClass"
                class="mt-0.5 inline-flex size-8 shrink-0 items-center justify-center rounded-md border border-slate-300 bg-white text-slate-700 hover:border-slate-900 hover:text-slate-900"
                :aria-label="t('shared::admin.layout.back')"
                :title="t('shared::admin.layout.back')"
                data-page-back
            >
                <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5" /><path d="m12 19-7-7 7-7" /></svg>
            </Link>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                    <h1 class="font-display text-2xl leading-tight tracking-[0.01em] text-slate-900">{{ title }}</h1>
                    <div v-if="$slots.badges" class="flex flex-wrap items-center gap-1.5" data-page-badges>
                        <slot name="badges" />
                    </div>
                </div>
                <p v-if="subtitle" class="mt-1.5 max-w-3xl text-sm text-slate-500">{{ subtitle }}</p>
            </div>
        </header>
        <div
            v-if="$slots.default"
            class="flex flex-wrap items-center gap-2 empty:hidden"
            data-page-actions
        >
            <slot />
        </div>
    </div>
</template>
