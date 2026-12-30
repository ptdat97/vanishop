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

interface Placement {
    id: number;
    title: string;
    url: string;
    footer: boolean;
    registration: boolean;
    checkout: boolean;
    /** Trang chính sách thiếu ít nhất một nơi. */
    incomplete: boolean;
}

const props = defineProps<{
    urls: { index: string; pages: string; menus: string | null };
    documents: Array<{ label: string; url: string }>;
    placements: Placement[];
    current: number | null;
    /** Nội dung đang hiện trên cửa hàng khác phiên bản đã công bố gần nhất. */
    hasChanges: boolean;
    versions: Array<{ number: number; note: string | null; published_at: string; url: string }>;
    pagination: ListPageProps;
    can: { manage: boolean };
}>();

const form = useForm({ note: '' });
const columns = [
    { key: 'number', label: t('vani-cms::admin.policies_index.version') },
    { key: 'published_at', label: t('vani-cms::admin.policies_index.effective_from') },
    { key: 'note', label: t('vani-cms::admin.policies_index.note') },
];

const places = ['footer', 'registration', 'checkout'] as const;
const placementColumns = [
    { key: 'title', label: t('vani-cms::admin.policies_index.page') },
    { key: 'footer', label: t('vani-cms::admin.policies_index.in_footer') },
    { key: 'registration', label: t('vani-cms::admin.policies_index.in_registration') },
    { key: 'checkout', label: t('vani-cms::admin.policies_index.in_checkout') },
];

async function publish(): Promise<void> {
    const confirmed = await confirmAction({
        title: t('vani-cms::admin.policies_index.confirm_title'),
        message: t('vani-cms::admin.policies_index.confirm_message'),
        confirmLabel: t('vani-cms::admin.policies_index.publish'),
    });
    if (confirmed !== false) {
        form.post(props.urls.index, { preserveScroll: true, onSuccess: () => form.reset() });
    }
}

const visit = (query: Record<string, number>): void => router.get(props.urls.index, query, { preserveScroll: true, preserveState: true });
</script>

<template>
    <Head :title="t('vani-cms::admin.policies_index.title')" />
    <PageHeader :title="t('vani-cms::admin.policies_index.title')" :subtitle="t('vani-cms::admin.policies_index.subtitle')" />

    <div class="grid gap-4 lg:grid-cols-2">
        <section :class="[panelClass, 'p-4']" data-policy-documents>
            <h2 class="mb-1 font-semibold">{{ t('vani-cms::admin.policies_index.documents') }}</h2>
            <p class="mb-3 text-sm text-slate-500">
                {{ t('vani-cms::admin.policies_index.documents_hint') }}
                <Link :href="urls.pages" class="text-indigo-700 hover:underline">{{ t('vani-cms::admin.policies_index.edit_pages') }}</Link>
            </p>
            <p v-if="!documents.length" class="text-sm text-slate-500">{{ t('vani-cms::admin.policies_index.no_documents') }}</p>
            <ul class="divide-y divide-slate-100 text-sm">
                <li v-for="(document, index) in documents" :key="index" class="py-2">
                    <a :href="document.url" target="_blank" rel="noopener" class="text-indigo-700 hover:underline">{{ document.label }}</a>
                </li>
            </ul>
        </section>

        <form :class="[panelClass, 'space-y-4 p-4 text-sm']" data-policy-publish @submit.prevent="publish">
            <p v-if="current === null" class="text-amber-800">{{ t('vani-cms::admin.policies_index.never_published') }}</p>
            <p v-else-if="hasChanges" class="text-amber-800">{{ t('vani-cms::admin.policies_index.has_changes', { number: current }) }}</p>
            <p v-else class="text-slate-600">{{ t('vani-cms::admin.policies_index.up_to_date', { number: current }) }}</p>

            <FormField v-if="can.manage" :label="t('vani-cms::admin.policies_index.note')" :hint="t('vani-cms::admin.policies_index.note_hint')" :error="form.errors.note">
                <textarea v-model="form.note" :class="inputClass" rows="2" maxlength="500" />
            </FormField>
            <button v-if="can.manage" type="submit" :class="primaryButton" :disabled="form.processing || !documents.length || !hasChanges">
                {{ t('vani-cms::admin.policies_index.publish') }}
            </button>
        </form>
    </div>

    <section class="mt-8" data-policy-placements>
        <h2 class="mb-1 font-semibold">{{ t('vani-cms::admin.policies_index.placements') }}</h2>
        <p class="mb-3 text-sm text-slate-500">
            {{ t('vani-cms::admin.policies_index.placements_hint') }}
            <Link v-if="urls.menus" :href="urls.menus" class="text-indigo-700 hover:underline">{{ t('vani-cms::admin.policies_index.edit_menus') }}</Link>
        </p>
        <p v-if="placements.some((page) => page.incomplete)" role="status" class="mb-3 text-sm text-amber-800">{{ t('vani-cms::admin.policies_index.placements_incomplete') }}</p>
        <DataTable :columns="placementColumns" :rows="placements" :row-key="(page) => page.id" :row-url="(page) => page.url" :empty-text="t('vani-cms::admin.policies_index.no_placements')">
            <template v-for="place in places" :key="place" #[`cell-${place}`]="{ row }">
                <StatusBadge v-if="row[place]" :label="t('vani-cms::admin.policies_index.present')" tone="success" />
                <StatusBadge v-else-if="row.incomplete" :label="t('vani-cms::admin.policies_index.missing')" tone="warning" />
                <span v-else class="text-slate-400">—</span>
            </template>
        </DataTable>
    </section>

    <h2 class="mt-8 mb-3 font-semibold">{{ t('vani-cms::admin.policies_index.versions') }}</h2>
    <DataTable :columns="columns" :rows="versions" :row-key="(version) => version.number" :row-url="(version) => version.url" :empty-text="t('vani-cms::admin.policies_index.no_versions')" />
    <Pagination :page="pagination" @change="(page) => visit({ page, per_page: pagination.per_page })" @per-page-change="(per_page) => visit({ per_page })" />
</template>
