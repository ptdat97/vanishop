<script setup lang="ts">
defineProps<{
    title: string;
    subtitle?: string;
}>();
</script>

<template>
    <div
        class="mb-5 flex flex-wrap items-end justify-between gap-x-6 gap-y-3 border-b border-slate-200 pb-4"
        data-page-header
    >
        <header class="min-w-0 flex-[1_1_12rem]" data-page-info>
            <h1 class="font-display text-2xl leading-tight tracking-[0.01em] text-slate-900">{{ title }}</h1>
            <p v-if="subtitle" class="mt-1.5 max-w-3xl text-sm text-slate-500">{{ subtitle }}</p>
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
