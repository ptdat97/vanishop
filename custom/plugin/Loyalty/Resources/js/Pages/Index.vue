<script setup lang="ts">
import MoneyInput from '@admin/Components/MoneyInput.vue';
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import DateInput from '@admin/Components/DateInput.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import Select from '@admin/Components/Select.vue';
import { inputClass, panelClass, primaryButton, secondaryButton } from '@admin/styles';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

interface Tier {
    id: number;
    code: string;
    name: string;
    threshold_amount: number;
    earn_multiplier: number;
    customer_group_id: number | null;
    birthday_points: number;
    customers: number;
}
interface Entry {
    id: number;
    at: string;
    type: string;
    type_label: string;
    points: number;
    points_label: string;
    customer: string;
    customer_url: string | null;
    order: string | null;
    reason: string | null;
}
interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
}

/** Admin → Marketing → Tích điểm (vani.loyalty): bảng hạng thành viên + sổ điểm toàn cửa hàng. */
const props = defineProps<{
    tiers: Tier[];
    lock_version: number;
    groups: Array<{ value: number; label: string }>;
    entries: Paginated<Entry>;
    filters: { phone: string; type: string; from: string; to: string };
    types: Array<{ value: string; label: string }>;
    urls: { index: string; tiers: string; settings: string };
    can: { manage: boolean };
}>();

const form = useForm({
    lock_version: props.lock_version,
    tiers: props.tiers.map(({ id, name, threshold_amount, earn_multiplier, customer_group_id, birthday_points }) => ({ id, name, threshold_amount, earn_multiplier, customer_group_id, birthday_points })),
});
const filters = reactive({ ...props.filters });
const columns = computed(() => [
    { key: 'at', label: t('vani-loyalty::admin.page.time') },
    { key: 'customer', label: t('vani-loyalty::admin.page.customer') },
    { key: 'type_label', label: t('vani-loyalty::admin.page.type') },
    { key: 'points', label: t('vani-loyalty::admin.page.points'), align: 'right' as const },
    { key: 'order', label: t('vani-loyalty::admin.page.order') },
    { key: 'reason', label: t('vani-loyalty::admin.page.note') },
]);
const tierColumns = computed(() => [
    { key: 'code', label: t('vani-loyalty::admin.page.code') },
    { key: 'name', label: t('vani-loyalty::admin.page.name') },
    { key: 'threshold_amount', label: t('vani-loyalty::admin.page.threshold') },
    { key: 'earn_multiplier', label: t('vani-loyalty::admin.page.multiplier') },
    { key: 'customer_group_id', label: t('vani-loyalty::admin.page.group') },
    { key: 'birthday_points', label: t('vani-loyalty::admin.page.birthday_points') },
    { key: 'customers', label: t('vani-loyalty::admin.page.customers'), align: 'right' as const },
]);
const tierErrors = computed(() => Object.entries(form.errors).filter(([key]) => key === 'tiers' || key === 'lock_version' || key.startsWith('tiers.')).map(([, message]) => message));

function save(): void {
    form.put(props.urls.tiers, { preserveScroll: true });
}
function search(page = 1): void {
    router.get(props.urls.index, { phone: filters.phone || undefined, type: filters.type || undefined, from: filters.from || undefined, to: filters.to || undefined, page: page > 1 ? page : undefined }, { preserveState: true, preserveScroll: true, only: ['entries', 'filters'] });
}
</script>

<template>
    <div class="space-y-6">
        <Head :title="t('vani-loyalty::admin.page.title')" />
        <PageHeader :title="t('vani-loyalty::admin.page.title')">
            <Link :href="urls.settings" :class="secondaryButton">{{ t('vani-loyalty::admin.page.settings') }}</Link>
        </PageHeader>

        <section :class="panelClass" class="p-4" data-loyalty-tiers>
            <h2 class="font-semibold">{{ t('vani-loyalty::admin.page.tiers') }}</h2>
            <p class="mb-3 text-sm text-slate-500">{{ t('vani-loyalty::admin.page.tiers_help') }}</p>
            <DataTable :columns="tierColumns" :rows="form.tiers" :row-label="(row) => row.name">
                <template #cell-code="{ index }"><span class="font-mono text-xs">{{ tiers[index].code }}</span></template>
                <template #cell-name="{ row }"><input v-model="row.name" :class="inputClass" :disabled="!can.manage" maxlength="60" :aria-label="t('vani-loyalty::admin.page.name')" /></template>
                <template #cell-threshold_amount="{ row }"><MoneyInput v-model="row.threshold_amount" :disabled="!can.manage" :aria-label="t('vani-loyalty::admin.page.threshold')" /></template>
                <template #cell-earn_multiplier="{ row }"><input v-model.number="row.earn_multiplier" type="number" min="0" max="10" step="0.1" :class="inputClass" :disabled="!can.manage" :aria-label="t('vani-loyalty::admin.page.multiplier')" /></template>
                <template #cell-customer_group_id="{ row }">
                    <Select v-model="row.customer_group_id" :options="groups" :empty-label="t('vani-loyalty::admin.page.no_group')" :empty-value="null" :disabled="!can.manage" :aria-label="t('vani-loyalty::admin.page.group')" />
                </template>
                <template #cell-birthday_points="{ row }"><input v-model.number="row.birthday_points" type="number" min="0" :class="inputClass" :disabled="!can.manage" :aria-label="t('vani-loyalty::admin.page.birthday_points')" /></template>
                <template #cell-customers="{ index }">{{ tiers[index].customers }}</template>
            </DataTable>
            <p v-for="message in tierErrors" :key="message" class="mt-2 text-sm text-red-600" role="alert">{{ message }}</p>
            <div v-if="can.manage" class="mt-3 flex justify-end">
                <button type="button" :class="primaryButton" :disabled="form.processing" data-loyalty-save @click="save">{{ t('vani-loyalty::admin.page.save') }}</button>
            </div>
        </section>

        <section class="space-y-3" data-loyalty-ledger>
            <h2 class="font-semibold">{{ t('vani-loyalty::admin.page.ledger') }}</h2>
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="search()">
                <label class="text-sm">
                    <span class="mb-1 block text-slate-600">{{ t('vani-loyalty::admin.page.phone') }}</span>
                    <input v-model="filters.phone" type="tel" maxlength="20" :class="inputClass" />
                </label>
                <label class="text-sm">
                    <span class="mb-1 block text-slate-600">{{ t('vani-loyalty::admin.page.type') }}</span>
                    <Select v-model="filters.type" :options="types" :empty-label="t('vani-loyalty::admin.page.all_types')" />
                </label>
                <label class="text-sm">
                    <span class="mb-1 block text-slate-600">{{ t('vani-loyalty::admin.page.from') }}</span>
                    <DateInput v-model="filters.from" :aria-label="t('vani-loyalty::admin.page.from')" />
                </label>
                <label class="text-sm">
                    <span class="mb-1 block text-slate-600">{{ t('vani-loyalty::admin.page.to') }}</span>
                    <DateInput v-model="filters.to" :aria-label="t('vani-loyalty::admin.page.to')" />
                </label>
                <button type="submit" :class="secondaryButton">{{ t('vani-loyalty::admin.page.filter') }}</button>
            </form>
            <DataTable :columns="columns" :rows="entries.data" :row-label="(row) => `${row.customer} ${row.type_label}`" :empty-text="t('vani-loyalty::admin.page.empty')">
                <template #cell-customer="{ row }">
                    <Link v-if="row.customer_url" :href="row.customer_url" class="hover:underline">{{ row.customer }}</Link>
                    <span v-else>{{ row.customer }}</span>
                </template>
                <template #cell-points="{ row }">
                    <span :class="row.points > 0 ? 'text-emerald-700' : row.points < 0 ? 'text-red-600' : 'text-slate-400'">{{ row.points_label }}</span>
                </template>
                <template #cell-order="{ row }">{{ row.order ?? '' }}</template>
                <template #cell-reason="{ row }">{{ row.reason ?? '' }}</template>
            </DataTable>
            <Pagination :current="entries.current_page" :last="entries.last_page" :from="entries.from" :to="entries.to" :total="entries.total" @change="search" />
        </section>
    </div>
</template>
