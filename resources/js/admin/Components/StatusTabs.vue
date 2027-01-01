<script lang="ts">
/** Một tab trạng thái/hàng đợi của danh sách: `key` rỗng = "Tất cả"; `count` null/không có = không hiện số. */
export type StatusTab = {
    key: string;
    label: string;
    count?: number | null;
    /** Hàng đợi cần nhân viên xử lý: số đếm > 0 được tô nổi. */
    needsAction?: boolean;
};
</script>

<script setup lang="ts">
/**
 * Dải tab trạng thái của trang danh sách (L116): một hàng cuộn ngang trên điện thoại, tab đang chọn gạch chân, số đếm cạnh
 * nhãn. Trang tự lọc khi nhận `select` (giữ tham số tab khi xoá bộ lọc: `useListQuery(url, { keep: [...] })`).
 */
defineProps<{
    tabs: StatusTab[];
    active: string;
    /** Nhãn cho trình đọc màn hình. */
    label: string;
}>();

const emit = defineEmits<{
    select: [key: string];
}>();
</script>

<template>
    <nav class="mb-4 flex gap-1 overflow-x-auto border-b border-slate-200 text-sm" :aria-label="label" data-status-tabs>
        <button v-for="tab in tabs" :key="tab.key" type="button" class="flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2"
            :class="tab.key === active ? 'border-indigo-600 font-medium text-indigo-700' : 'border-transparent text-slate-600 hover:text-slate-900'"
            :aria-current="tab.key === active ? 'page' : undefined" :data-status-tab="tab.key || 'all'"
            @click="tab.key !== active && emit('select', tab.key)">
            {{ tab.label }}
            <span v-if="tab.needsAction && (tab.count ?? 0) > 0" class="rounded-full bg-amber-100 px-1.5 text-xs font-medium text-amber-800">{{ tab.count }}</span>
            <span v-else-if="tab.count !== undefined && tab.count !== null" class="text-xs text-slate-400">{{ tab.count }}</span>
        </button>
    </nav>
</template>
