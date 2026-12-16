<script setup lang="ts">
import FormSaveBar from '@admin/Components/FormSaveBar.vue';
import PageHeader from '@admin/Components/PageHeader.vue';

/**
 * Khuôn trang tạo/sửa chung của thương hiệu, danh mục, bộ sưu tập: đầu trang (mũi tên quay lại), cột chính
 * (nội dung, SEO, phần form của plugin), cột phụ (đường dẫn, hiển thị, ảnh) và thanh lưu dính đáy (Xoá, Lưu).
 * `deleteHint`: lý do chưa xoá được (nút Xoá bị khoá, hiện lý do khi rê chuột).
 */
defineProps<{ title: string; backUrl: string; processing: boolean; dirty: boolean; canDelete?: boolean; deleteHint?: string | null }>();
defineEmits<{ submit: []; delete: [] }>();
</script>

<template>
    <div>
        <PageHeader :title="title" :back-url="backUrl" />

        <form data-taxonomy-form @submit.prevent="$emit('submit')">
            <div class="grid gap-6 lg:grid-cols-3">
                <div class="space-y-6 lg:col-span-2">
                    <slot />
                </div>
                <div class="space-y-6">
                    <div class="space-y-4 rounded-lg border border-slate-200 bg-white p-5">
                        <slot name="aside" />
                    </div>
                    <slot name="aside-after" />
                </div>
            </div>
            <FormSaveBar
                :processing="processing"
                :dirty="dirty"
                :deletable="canDelete || !!deleteHint"
                :delete-disabled="!canDelete"
                :delete-hint="deleteHint"
                @delete="$emit('delete')"
            />
        </form>
    </div>
</template>
