<script lang="ts">
import { ArrowDown, ArrowLeft, ArrowRight, ArrowUp, ArrowUpRight, Calendar, Check, ChevronDown, ChevronLeft, ChevronRight, ChevronsUpDown, ChevronUp, CircleAlert, CircleCheck, Folder, Folders, Info, Play, Star, TriangleAlert, X } from 'lucide';

const icons = {
    'arrow-down': ArrowDown,
    'arrow-left': ArrowLeft,
    'arrow-right': ArrowRight,
    'arrow-up': ArrowUp,
    'arrow-up-right': ArrowUpRight,
    calendar: Calendar,
    check: Check,
    'chevron-down': ChevronDown,
    'chevron-left': ChevronLeft,
    'chevron-right': ChevronRight,
    'chevron-up': ChevronUp,
    'chevrons-up-down': ChevronsUpDown,
    'circle-alert': CircleAlert,
    'circle-check': CircleCheck,
    folder: Folder,
    folders: Folders,
    info: Info,
    play: Play,
    star: Star,
    'triangle-alert': TriangleAlert,
    x: X,
};
export type IconName = keyof typeof icons;
</script>

<script setup lang="ts">
/** Biểu tượng Lucide của Admin: `<Icon name="x" class="size-4" />`. Hình lấy từ gói `lucide`; cỡ theo `class`; nhãn đặt ở nút. */
defineProps<{ name: IconName }>();
</script>

<template>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <component :is="tag" v-for="([tag, attributes], index) in icons[name]" :key="index" v-bind="attributes" />
    </svg>
</template>
