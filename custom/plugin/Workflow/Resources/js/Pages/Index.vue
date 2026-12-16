<script setup lang="ts">
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { primaryButton, secondaryButton } from '@admin/styles';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface Row {
    id: number;
    name: string;
    trigger: string;
    trigger_label: string;
    active: boolean;
    runs_30d: number;
    failed: number;
    waiting: number;
    warnings: string[];
    edit_url: string;
    active_url: string;
    failed_url: string;
}

/** Admin → Marketing → Tự động hoá (vani.workflow): danh sách luật "Khi · Nếu · Thì". */
const props = defineProps<{
    rules: Row[];
    urls: { create: string; templates: string; runs: string };
    can: { manage: boolean };
}>();

const columns = computed(() => [
    { key: 'name', label: t('vani-workflow::admin.index.name'), class: 'font-medium' },
    { key: 'runs_30d', label: t('vani-workflow::admin.index.runs_30d'), align: 'right' as const },
    { key: 'failed', label: t('vani-workflow::admin.index.failed'), align: 'right' as const },
    { key: 'waiting', label: t('vani-workflow::admin.index.waiting'), align: 'right' as const },
    { key: 'active', label: t('vani-workflow::admin.index.active') },
]);

function toggle(row: Row): void {
    router.post(row.active_url, { active: !row.active }, { preserveScroll: true });
}
const creatingTemplates = ref(false);
function createTemplates(): void {
    if (creatingTemplates.value) return;
    creatingTemplates.value = true;
    router.post(props.urls.templates, {}, { preserveScroll: true, onFinish: () => (creatingTemplates.value = false) });
}
</script>

<template>
    <div>
        <Head :title="t('vani-workflow::admin.index.title')" />
        <PageHeader :title="t('vani-workflow::admin.index.title')" :subtitle="t('vani-workflow::admin.index.subtitle')">
            <Link :href="urls.runs" :class="secondaryButton">{{ t('vani-workflow::admin.index.runs') }}</Link>
            <button v-if="can.manage" type="button" :class="secondaryButton" :disabled="creatingTemplates" data-workflow-templates @click="createTemplates">{{ t('vani-workflow::admin.index.from_templates') }}</button>
            <Link v-if="can.manage" :href="urls.create" :class="primaryButton">{{ t('vani-workflow::admin.index.add') }}</Link>
        </PageHeader>
        <DataTable :columns="columns" :rows="rules" :row-label="(row) => row.name" :row-url="(row) => row.edit_url" :empty-text="t('vani-workflow::admin.index.empty')">
            <template #cell-name="{ row }">
                <span class="font-medium">{{ row.name }}</span>
                <div class="text-xs text-slate-500">{{ t('vani-workflow::admin.index.when', { trigger: row.trigger_label }) }}</div>
                <div v-for="warning in row.warnings" :key="warning" class="text-xs text-amber-700" data-workflow-warning>⚠ {{ warning }}</div>
            </template>
            <template #cell-failed="{ row }">
                <Link v-if="row.failed" :href="row.failed_url" class="font-medium text-red-600 hover:underline">{{ row.failed }}</Link>
                <span v-else class="text-slate-400">0</span>
            </template>
            <template #cell-active="{ row }">
                <button v-if="can.manage" type="button" class="text-left" :aria-pressed="row.active" @click="toggle(row)">
                    <StatusBadge :label="t(row.active ? 'vani-workflow::admin.index.on' : 'vani-workflow::admin.index.off')" :tone="row.active ? 'success' : 'neutral'" />
                </button>
                <StatusBadge v-else :label="t(row.active ? 'vani-workflow::admin.index.on' : 'vani-workflow::admin.index.off')" :tone="row.active ? 'success' : 'neutral'" />
            </template>
        </DataTable>
    </div>
</template>
