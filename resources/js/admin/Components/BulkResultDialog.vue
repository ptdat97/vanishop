<script setup lang="ts">
import AdminButton from '@admin/Components/AdminButton.vue';
import Dialog from '@admin/Components/Dialog.vue';
import { bulkResultState, groupSkipped } from '@admin/bulkResult';
import { t } from '@admin/i18n';
import { computed } from 'vue';

/** Kết quả thao tác hàng loạt có mục bị bỏ qua (server: `BulkResult`); gắn một lần trong AdminLayout, gom theo lý do. */
const open = computed({
    get: () => bulkResultState.current !== null,
    set: (value: boolean) => {
        if (!value) bulkResultState.current = null;
    },
});
const groups = computed(() => groupSkipped(bulkResultState.current?.skipped ?? []));
</script>

<template>
    <Dialog v-model:open="open" :title="t('shared::admin.bulk_result.title', { count: bulkResultState.current?.skipped.length ?? 0 })">
        <div class="space-y-4 text-sm" data-bulk-result>
            <p class="text-slate-700">{{ bulkResultState.current?.message }}</p>
            <section v-for="group in groups" :key="group.reason" class="rounded-md border border-slate-200 bg-white p-3">
                <h3 class="font-medium text-slate-900">{{ group.reason }}</h3>
                <ul class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                    <li v-for="(item, index) in group.items" :key="index">
                        <a v-if="item.url" :href="item.url" target="_blank" rel="noopener" class="text-indigo-700 hover:underline">{{ item.label }}</a>
                        <span v-else>{{ item.label }}</span>
                    </li>
                </ul>
            </section>
        </div>
        <template #footer>
            <AdminButton class="ml-auto" @click="open = false">{{ t('shared::admin.dialog.close') }}</AdminButton>
        </template>
    </Dialog>
</template>
