<script setup lang="ts">
import { useTemplateRef } from 'vue';
import AdminButton from './AdminButton.vue';

defineProps<{
    title: string;
    subtitle?: string;
    save?: { form: string; label: string; disabled?: boolean } | null;
}>();

const actions = useTemplateRef<HTMLElement>('actions');
defineExpose({ actions });
</script>

<template>
    <div
        :class="save || $slots.save ? 'contents' : 'mb-5 flex flex-wrap items-end justify-between gap-x-6 gap-y-3 border-b border-slate-200 pb-4'"
        data-page-header
    >
        <header class="min-w-0" :class="save || $slots.save ? 'mb-3' : 'flex-[1_1_12rem]'" data-page-info>
            <h1 class="font-display text-2xl leading-tight tracking-[0.01em] text-slate-900">{{ title }}</h1>
            <p v-if="subtitle" class="mt-1.5 max-w-3xl text-sm text-slate-500">{{ subtitle }}</p>
        </header>
        <div
            v-if="$slots.default || $slots.save || save"
            ref="actions"
            class="flex flex-wrap items-center gap-2 empty:hidden"
            :class="save || $slots.save ? 'sticky top-[var(--admin-topbar-height,0px)] z-20 mb-6 justify-end border-b border-slate-200 bg-white px-3 py-2' : ''"
            data-page-actions
        >
            <slot />
            <slot name="save">
                <AdminButton v-if="save" type="submit" variant="primary" :form="save.form" :disabled="save.disabled" data-page-save>{{ save.label }}</AdminButton>
            </slot>
        </div>
    </div>
</template>
