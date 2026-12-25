<script setup lang="ts">
import { t } from '@admin/i18n';
import { useListQuery } from '@admin/list';
import Combobox from '@admin/Components/Combobox.vue';
import DataTable from '@admin/Components/DataTable.vue';
import DateInput from '@admin/Components/DateInput.vue';
import ListFilterBar from '@admin/Components/ListFilterBar.vue';
import Offcanvas from '@admin/Components/Offcanvas.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import Select from '@admin/Components/Select.vue';
import { filterChips } from '@admin/listFilters';
import { labelOptions } from '@admin/options';
import { inputClass, secondaryButton } from '@admin/styles';
import type { ListPageProps } from '@admin/types';
import { Head, Link } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

interface AuditRow {
    id: number;
    at: string;
    actor: string;
    action: string;
    action_code: string;
    subject: { type: string; code: string | null; url: string | null } | null;
    changes: Array<{ label: string; value: string }>;
    ip: string | null;
    user_agent: string | null;
    correlation_id: string | null;
}

const props = defineProps<{
    baseUrl: string;
    filters: { actor: string | null; action: string | null; subject_type: string | null; subject: string; from: string | null; to: string | null };
    staff: Array<{ value: string; label: string }>;
    actors: Record<string, string>;
    actions: Record<string, string>;
    subjects: Record<string, string>;
    logs: AuditRow[];
    pagination: ListPageProps;
}>();

const columns = [
    { key: 'at', label: t('identity::admin.audit_index.time'), class: 'text-xs whitespace-nowrap' },
    { key: 'actor', label: t('identity::admin.audit_index.actor') },
    { key: 'action', label: t('identity::admin.audit_index.action') },
    { key: 'subject', label: t('identity::admin.audit_index.subject') },
];
const actorOptions = computed(() => [...labelOptions(props.actors), ...props.staff]);
const actionOptions = computed(() => labelOptions(props.actions));
const filters = reactive({
    actor: props.filters.actor ?? '',
    action: props.filters.action ?? '',
    subject_type: props.filters.subject_type ?? '',
    subject: props.filters.subject,
    from: props.filters.from,
    to: props.filters.to,
});
const list = useListQuery(() => props.baseUrl);
const chips = computed(() =>
    filterChips([
        { key: 'actor', label: t('identity::admin.audit_index.actor'), value: props.filters.actor, options: actorOptions.value },
        { key: 'action', label: t('identity::admin.audit_index.action'), value: props.filters.action, options: props.actions },
        { key: 'subject_type', label: t('identity::admin.audit_index.subject'), value: props.filters.subject_type, options: props.subjects },
        { key: 'subject', label: t('identity::admin.audit_index.subject_code'), value: props.filters.subject },
        { key: 'from', label: t('identity::admin.audit_index.from'), value: props.filters.from },
        { key: 'to', label: t('identity::admin.audit_index.to'), value: props.filters.to },
    ]),
);

const open = ref(false);
const selected = ref<AuditRow | null>(null);
const details = computed(() =>
    selected.value === null
        ? []
        : [
              { label: t('identity::admin.audit_index.action_code'), value: selected.value.action_code },
              { label: t('identity::admin.audit_index.ip'), value: selected.value.ip },
              { label: t('identity::admin.audit_index.browser'), value: selected.value.user_agent },
              { label: t('identity::admin.audit_index.correlation'), value: selected.value.correlation_id },
          ].filter((row) => row.value),
);

function subjectText(row: AuditRow): string {
    return row.subject === null ? '—' : [row.subject.type, row.subject.code].filter(Boolean).join(' ');
}

function show(row: AuditRow): void {
    selected.value = row;
    open.value = true;
}

function search(page?: number, pageSize = props.pagination.per_page): void {
    list.visit({ ...filters, page, per_page: pageSize });
}

function removeFilter(key: string): void {
    Object.assign(filters, { [key]: key === 'from' || key === 'to' ? null : '' });
    search();
}
</script>

<template>
    <Head :title="t('identity::admin.audit_index.title')" />
    <PageHeader :title="t('identity::admin.audit_index.title')" :subtitle="t('identity::admin.audit_index.subtitle', { total: pagination.total })" />

    <ListFilterBar :list="list" :chips="chips" @submit="search()" @remove="removeFilter">
        <input v-model="filters.subject" :class="[inputClass, 'w-52']" :placeholder="t('identity::admin.audit_index.subject_placeholder')" :aria-label="t('identity::admin.audit_index.subject_code')" />
        <div class="w-48">
            <Select v-model="filters.subject_type" :options="labelOptions(subjects)" :empty-label="t('identity::admin.audit_index.all_subjects')" :aria-label="t('identity::admin.audit_index.subject')" />
        </div>
        <div class="w-48">
            <Select v-model="filters.actor" :options="actorOptions" :empty-label="t('identity::admin.audit_index.all_staff')" :aria-label="t('identity::admin.audit_index.actor')" />
        </div>
        <div class="w-60">
            <Combobox v-model="filters.action" :options="actionOptions" :placeholder="t('identity::admin.audit_index.all_actions')" :aria-label="t('identity::admin.audit_index.action')" />
        </div>
        <DateInput v-model="filters.from" :aria-label="t('identity::admin.audit_index.from')" />
        <DateInput v-model="filters.to" :aria-label="t('identity::admin.audit_index.to')" />
        <button type="submit" :class="secondaryButton">{{ t('identity::admin.audit_index.apply') }}</button>
    </ListFilterBar>

    <DataTable :columns="columns" :rows="logs" :list="list" :row-label="(row) => row.action" :row-click="show" :empty-text="t('identity::admin.audit_index.empty')">
        <template #cell-subject="{ row }">
            <Link v-if="row.subject?.url" :href="row.subject.url" class="underline underline-offset-2">{{ subjectText(row) }}</Link>
            <template v-else>{{ subjectText(row) }}</template>
        </template>
    </DataTable>

    <Pagination :page="pagination" @change="search($event)" @per-page-change="search(1, $event)" />

    <Offcanvas v-model:open="open" :title="selected?.action ?? ''" :subtitle="selected ? `${selected.at} · ${selected.actor}` : undefined">
        <div v-if="selected" class="space-y-6 text-sm" data-audit-detail>
            <p v-if="selected.subject">
                <Link v-if="selected.subject.url" :href="selected.subject.url" class="font-medium underline underline-offset-2">{{ t('identity::admin.audit_index.open_subject', { subject: subjectText(selected) }) }}</Link>
                <span v-else class="font-medium">{{ subjectText(selected) }}</span>
            </p>
            <section>
                <h3 class="mb-2 font-medium">{{ t('identity::admin.audit_index.changes') }}</h3>
                <p v-if="selected.changes.length === 0" class="text-slate-500">{{ t('identity::admin.audit_index.no_changes') }}</p>
                <dl v-else class="divide-y divide-slate-100">
                    <div v-for="(row, index) in selected.changes" :key="index" class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3 py-2">
                        <dt class="break-words text-slate-500">{{ row.label }}</dt>
                        <dd class="break-words whitespace-pre-wrap">{{ row.value }}</dd>
                    </div>
                </dl>
            </section>
            <dl class="divide-y divide-slate-100 border-t border-slate-200 text-xs">
                <div v-for="row in details" :key="row.label" class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3 py-2">
                    <dt class="text-slate-500">{{ row.label }}</dt>
                    <dd class="font-mono break-all">{{ row.value }}</dd>
                </div>
            </dl>
        </div>
    </Offcanvas>
</template>
