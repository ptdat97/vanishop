<script lang="ts">
import { ArrowDown, ArrowLeft, ArrowRight, ArrowUp, ArrowUpRight, Blocks, BookOpen, Calendar, ChartColumn, Check, ChevronDown, ChevronLeft, ChevronRight, ChevronsUpDown, ChevronUp, CircleAlert, CircleCheck, Folder, Folders, Info, LayoutDashboard, Megaphone, Palette, Play, Puzzle, ServerCog, Settings, Shirt, ShoppingBag, Star, TriangleAlert, Users, X } from 'lucide';

const icons = {
    'arrow-down': ArrowDown,
    'arrow-left': ArrowLeft,
    'arrow-right': ArrowRight,
    'arrow-up': ArrowUp,
    'arrow-up-right': ArrowUpRight,
    blocks: Blocks,
    'book-open': BookOpen,
    calendar: Calendar,
    'chart-column': ChartColumn,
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
    'layout-dashboard': LayoutDashboard,
    megaphone: Megaphone,
    palette: Palette,
    play: Play,
    puzzle: Puzzle,
    'server-cog': ServerCog,
    settings: Settings,
    shirt: Shirt,
    'shopping-bag': ShoppingBag,
    star: Star,
    'triangle-alert': TriangleAlert,
    users: Users,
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
