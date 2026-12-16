<script setup lang="ts">
import { t } from '@admin/i18n';
import { dangerButton, primaryButton } from '@admin/styles';

/**
 * Thanh lưu dính đáy trang của mọi form tạo/sửa: Xoá (nếu có) bên trái, nhắc "có thay đổi chưa lưu" và nút Lưu bên phải.
 * Đặt trong `<form>` (nút Lưu là `submit`); đặt ngoài form thì truyền `form` = id của form. Thao tác trạng thái
 * (Huỷ phiếu, Dừng chiến dịch…) để ở `PageHeader`, không đặt ở đây.
 */
withDefaults(
    defineProps<{
        processing: boolean;
        dirty?: boolean;
        form?: string;
        saveLabel?: string;
        disabled?: boolean;
        /** Hiện nút Xoá (phát sự kiện `delete`). */
        deletable?: boolean;
        deleteLabel?: string;
        deleteDisabled?: boolean;
        /** Lý do không xoá được, hiện cạnh nút Xoá bị khoá. */
        deleteHint?: string | null;
    }>(),
    { dirty: false, form: undefined, saveLabel: undefined, disabled: false, deletable: false, deleteLabel: undefined, deleteDisabled: false, deleteHint: null },
);
defineEmits<{ delete: [] }>();
</script>

<template>
    <div
        class="sticky bottom-0 z-20 -mx-4 mt-6 flex flex-wrap items-center gap-3 border-t border-slate-200 bg-white/95 px-4 py-3 backdrop-blur sm:-mx-8 sm:px-8"
        data-form-save-bar
    >
        <button
            v-if="deletable"
            type="button"
            :class="dangerButton"
            :disabled="deleteDisabled || processing"
            data-form-delete
            @click="$emit('delete')"
        >
            {{ deleteLabel ?? t('shared::admin.forms.delete') }}
        </button>
        <span v-if="deletable && deleteDisabled && deleteHint" class="text-xs text-slate-500" data-form-delete-hint>{{ deleteHint }}</span>
        <slot name="start" />
        <span v-if="dirty" class="ml-auto text-sm text-slate-500" data-form-dirty>{{ t('shared::admin.forms.unsaved') }}</span>
        <button
            type="submit"
            :form="form"
            :class="[primaryButton, dirty ? '' : 'ml-auto']"
            :disabled="processing || disabled"
            data-form-save
        >
            {{ processing ? t('shared::admin.forms.saving') : saveLabel ?? t('shared::admin.forms.save') }}
        </button>
    </div>
</template>
