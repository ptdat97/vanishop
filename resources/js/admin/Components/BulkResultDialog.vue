<script setup lang="ts">
import AdminButton from '@admin/Components/AdminButton.vue';
import Dialog from '@admin/Components/Dialog.vue';
import SkippedItems from '@admin/Components/SkippedItems.vue';
import { bulkResultState } from '@admin/bulkResult';
import { t } from '@admin/i18n';
import { computed } from 'vue';

/** Kết quả thao tác hàng loạt có mục bị bỏ qua (server: `BulkResult`); gắn một lần trong AdminLayout, gom theo lý do. */
const open = computed({
    get: () => bulkResultState.current !== null,
    set: (value: boolean) => {
        if (!value) bulkResultState.current = null;
    },
});
</script>

<template>
    <Dialog v-model:open="open" :title="t('shared::admin.bulk_result.title', { count: bulkResultState.current?.skipped.length ?? 0 })">
        <div class="space-y-4 text-sm" data-bulk-result>
            <p class="text-slate-700">{{ bulkResultState.current?.message }}</p>
            <SkippedItems :items="bulkResultState.current?.skipped ?? []" />
        </div>
        <template #footer>
            <AdminButton class="ml-auto" @click="open = false">{{ t('shared::admin.dialog.close') }}</AdminButton>
        </template>
    </Dialog>
</template>
