<script setup lang="ts">
import { t } from '@admin/i18n';
import AdminPanel from '@admin/Components/AdminPanel.vue';

/** Lượt "Chạy ngay" chờ quá lâu: chưa có worker cho queue `bulk` (queue:work hoặc Horizon) — kèm lệnh chạy worker. */
defineProps<{ command: string; minutes: number; horizon: boolean }>();
</script>

<template>
    <AdminPanel as="section" class="mb-4 border-amber-300 bg-amber-50 p-4 text-sm text-amber-900" role="alert" data-operations-queue-stalled>
        <p>{{ t(horizon ? 'extension::admin.operations_index.queue_stalled_horizon' : 'extension::admin.operations_index.queue_stalled', { minutes }) }}</p>
        <code class="mt-2 block rounded-sm bg-white px-2 py-1 text-xs text-slate-800 select-all">{{ command }}</code>
    </AdminPanel>
</template>
