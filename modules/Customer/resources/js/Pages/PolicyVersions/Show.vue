<script setup lang="ts">
import PageHeader from '@admin/Components/PageHeader.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { t } from '@admin/i18n';
import { panelClass } from '@admin/styles';
import { Head } from '@inertiajs/vue3';

defineProps<{
    backUrl: string | null;
    version: { number: number; important: boolean; note: string | null; published_at: string };
    documents: Array<{ locale: string; label: string; items: Array<{ label: string; url: string; html: string | null }> }>;
}>();
</script>

<template>
    <Head :title="t('customer::admin.policy_version.title', { number: version.number })" />
    <PageHeader :title="t('customer::admin.policy_version.title', { number: version.number })" :subtitle="t('customer::admin.policy_version.published_at', { at: version.published_at })" :back-url="backUrl ?? undefined">
        <template #badges>
            <StatusBadge :label="version.important ? t('customer::admin.policy_version.important') : t('customer::admin.policy_version.minor')" :tone="version.important ? 'warning' : 'neutral'" />
        </template>
    </PageHeader>

    <p v-if="version.note" class="mb-4 text-sm text-slate-600">{{ version.note }}</p>

    <section v-for="group in documents" :key="group.locale" class="mb-6 space-y-3">
        <h2 v-if="documents.length > 1" class="font-semibold">{{ group.label }}</h2>
        <details v-for="(item, index) in group.items" :key="index" :class="panelClass" :open="group.items.length === 1">
            <summary class="cursor-pointer px-4 py-3 text-sm font-medium">{{ item.label }}</summary>
            <!-- HTML đã lọc lúc công bố (RichText). -->
            <div v-if="item.html !== null" class="vani-admin-prose border-t border-slate-200 p-4 text-sm" v-html="item.html" />
            <p v-else class="border-t border-slate-200 p-4 text-sm text-slate-500">{{ t('customer::admin.policy_version.link_only') }} <span class="break-all">{{ item.url }}</span></p>
        </details>
    </section>
</template>

<style scoped>
.vani-admin-prose :deep(h2),
.vani-admin-prose :deep(h3) {
    margin-top: 1rem;
    font-weight: 600;
}
.vani-admin-prose :deep(p),
.vani-admin-prose :deep(ul),
.vani-admin-prose :deep(ol),
.vani-admin-prose :deep(table) {
    margin-top: 0.5rem;
}
.vani-admin-prose :deep(ul) {
    list-style: disc;
    padding-left: 1.25rem;
}
.vani-admin-prose :deep(ol) {
    list-style: decimal;
    padding-left: 1.25rem;
}
.vani-admin-prose :deep(a) {
    text-decoration: underline;
}
</style>
