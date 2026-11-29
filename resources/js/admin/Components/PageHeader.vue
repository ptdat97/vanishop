<script setup lang="ts">
import AdminButton from './AdminButton.vue';

defineProps<{
    title: string;
    subtitle?: string;
    save?: { form: string; label: string; disabled?: boolean } | null;
}>();
</script>

<template>
    <header
        class="mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-3 border-b border-slate-200"
        :class="save || $slots.save ? 'sticky top-[var(--admin-topbar-height,0px)] z-20 bg-white px-3 py-3' : 'pb-5'"
        data-page-header
    >
        <div class="min-w-0">
            <h1 class="font-display text-2xl leading-tight tracking-[0.01em] text-slate-900">{{ title }}</h1>
            <p v-if="subtitle" class="mt-1.5 max-w-3xl text-sm text-slate-500">{{ subtitle }}</p>
        </div>
        <div v-if="$slots.default || $slots.save || save" class="flex flex-wrap items-center gap-2">
            <slot />
            <slot name="save">
                <AdminButton v-if="save" type="submit" variant="primary" :form="save.form" :disabled="save.disabled" data-page-save>{{ save.label }}</AdminButton>
            </slot>
        </div>
    </header>
</template>
