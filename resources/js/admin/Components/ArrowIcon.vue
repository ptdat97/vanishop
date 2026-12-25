<script setup lang="ts">
/** Mũi tên của Admin (hình Lucide cùng tên): phân trang, lịch, sắp xếp, mở danh sách, khoảng "từ → đến". Cỡ theo `class`, vd. `size-4`; nhãn đặt ở nút. */
defineProps<{ name: keyof typeof paths }>();
</script>

<script lang="ts">
const paths = {
    'arrow-down': 'M12 5v14M19 12l-7 7-7-7',
    'arrow-left': 'M12 19l-7-7 7-7M19 12H5',
    'arrow-right': 'M5 12h14M12 5l7 7-7 7',
    'arrow-up': 'M5 12l7-7 7 7M12 19V5',
    'chevron-down': 'M6 9l6 6 6-6',
    'chevron-left': 'M15 18l-6-6 6-6',
    'chevron-right': 'M9 18l6-6-6-6',
    'chevron-up': 'M18 15l-6-6-6 6',
    'chevrons-up-down': 'M7 15l5 5 5-5M7 9l5-5 5 5',
} as const;
</script>

<template>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="paths[name]" /></svg>
</template>
