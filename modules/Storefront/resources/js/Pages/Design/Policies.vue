<script setup lang="ts">
import DataTable from '@admin/Components/DataTable.vue';
import FormField from '@admin/Components/FormField.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { confirmAction } from '@admin/confirm';
import { t } from '@admin/i18n';
import { inputClass, panelClass, primaryButton } from '@admin/styles';
import type { ListPageProps } from '@admin/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    baseUrl: string;
    menuUrl: string;
    documents: Array<{ label: string; url: string; has_content: boolean }>;
    current: { number: number; important: boolean } | null;
    /** Nội dung đang hiện trên cửa hàng khác phiên bản đã công bố gần nhất. */
    hasChanges: boolean;
    versions: Array<{ number: number; important: boolean; note: string | null; published_at: string; url: string }>;
    pagination: ListPageProps;
}>();

const form = useForm<{ important: boolean | null; note: string }>({ important: null, note: '' });
const errors = computed(() => form.errors as Record<string, string | undefined>);
const publishable = computed(() => props.documents.some((document) => document.has_content));
const choices = [
    { value: false, key: 'minor' },
    { value: true, key: 'important' },
] as const;
const columns = [
    { key: 'number', label: t('storefront::admin.design_policies.version') },
    { key: 'published_at', label: t('storefront::admin.design_policies.effective_from') },
    { key: 'important', label: t('storefront::admin.design_policies.change') },
    { key: 'note', label: t('storefront::admin.design_policies.note') },
];

async function publish(): Promise<void> {
    const confirmed = await confirmAction({
        title: t('storefront::admin.design_policies.confirm_title'),
        message: form.important ? t('storefront::admin.design_policies.confirm_important') : t('storefront::admin.design_policies.confirm_minor'),
        confirmLabel: t('storefront::admin.design_policies.publish'),
    });
    if (confirmed !== false) {
        form.post(props.baseUrl, { preserveScroll: true, onSuccess: () => form.reset() });
    }
}

const visit = (query: Record<string, number>): void => router.get(props.baseUrl, query, { preserveScroll: true, preserveState: true });
</script>

<template>
    <Head :title="t('storefront::admin.design_policies.title')" />
    <PageHeader :title="t('storefront::admin.design_policies.title')" :subtitle="t('storefront::admin.design_policies.subtitle')" />

    <div class="grid gap-4 lg:grid-cols-2">
        <section :class="[panelClass, 'p-4']" data-policy-documents>
            <h2 class="mb-1 font-semibold">{{ t('storefront::admin.design_policies.documents') }}</h2>
            <p class="mb-3 text-sm text-slate-500">
                {{ t('storefront::admin.design_policies.documents_hint') }}
                <Link :href="menuUrl" class="text-indigo-700 hover:underline">{{ t('storefront::admin.design_policies.edit_menu') }}</Link>
            </p>
            <p v-if="!documents.length" class="text-sm text-slate-500">{{ t('storefront::admin.design_policies.no_documents') }}</p>
            <ul class="divide-y divide-slate-100 text-sm">
                <li v-for="(document, index) in documents" :key="index" class="py-2">
                    <a :href="document.url" target="_blank" rel="noopener" class="text-indigo-700 hover:underline">{{ document.label }}</a>
                    <p v-if="!document.has_content" class="text-xs text-amber-700">{{ t('storefront::admin.design_policies.link_only') }}</p>
                </li>
            </ul>
        </section>

        <form :class="[panelClass, 'space-y-4 p-4 text-sm']" data-policy-publish @submit.prevent="publish">
            <p v-if="current === null" class="text-amber-800">{{ t('storefront::admin.design_policies.never_published') }}</p>
            <p v-else-if="hasChanges" class="text-amber-800">{{ t('storefront::admin.design_policies.has_changes', { number: current.number }) }}</p>
            <p v-else class="text-slate-600">{{ t('storefront::admin.design_policies.up_to_date', { number: current.number }) }}</p>

            <fieldset class="space-y-2">
                <legend class="mb-2 font-medium">{{ t('storefront::admin.design_policies.change') }}</legend>
                <label v-for="choice in choices" :key="choice.key" class="flex items-start gap-2">
                    <input v-model="form.important" type="radio" name="important" :value="choice.value" class="mt-0.5" />
                    <span>
                        {{ t(`storefront::admin.design_policies.changes.${choice.key}`) }}
                        <span class="block text-xs text-slate-500">{{ t(`storefront::admin.design_policies.changes.${choice.key}_help`) }}</span>
                    </span>
                </label>
                <p v-if="errors.important" class="text-xs text-red-600">{{ errors.important }}</p>
            </fieldset>
            <FormField :label="t('storefront::admin.design_policies.note')" :hint="t('storefront::admin.design_policies.note_hint')" :error="errors.note">
                <textarea v-model="form.note" :class="inputClass" rows="2" maxlength="500" />
            </FormField>
            <button type="submit" :class="primaryButton" :disabled="form.processing || form.important === null || !publishable || (!hasChanges && !(form.important && !current?.important))">
                {{ t('storefront::admin.design_policies.publish') }}
            </button>
        </form>
    </div>

    <h2 class="mt-8 mb-3 font-semibold">{{ t('storefront::admin.design_policies.versions') }}</h2>
    <DataTable :columns="columns" :rows="versions" :row-key="(version) => version.number" :row-url="(version) => version.url" :empty-text="t('storefront::admin.design_policies.no_versions')">
        <template #cell-important="{ row }">
            <StatusBadge :label="t(`storefront::admin.design_policies.changes.${row.important ? 'important' : 'minor'}`)" :tone="row.important ? 'warning' : 'neutral'" />
        </template>
    </DataTable>
    <Pagination :page="pagination" @change="(page) => visit({ page, per_page: pagination.per_page })" @per-page-change="(per_page) => visit({ per_page })" />
</template>
