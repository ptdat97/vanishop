<script setup lang="ts">
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import Select from '@admin/Components/Select.vue';
import { useListQuery } from '@admin/list';
import { recordOptions } from '@admin/options';
import { inputClass, secondaryButton } from '@admin/styles';
import type { ListPageProps } from '@admin/types';
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';

type Candidate = { code: string; name: string; priority: number; amount: string; selected: boolean; outcome: string };
type Row = { id: number; sku: string; product: string | null; price: string | null; compare_at: string | null; reason: string; candidates: Candidate[]; excluded: string[] };

/** Vì sao SKU đang có giá này: lý do thắng, các bảng giá đã xét, bảng bị loại. */
const props = defineProps<{
    filters: { q: string; group: number | null };
    groups: Array<{ id: number; label: string }>;
    rows: Row[];
    pagination: ListPageProps;
    baseUrl: string;
}>();

const q = ref(props.filters.q);
const group = ref<number | ''>(props.filters.group ?? '');
const list = useListQuery(() => props.baseUrl);
const columns = [
    { key: 'sku', label: 'SKU', class: 'font-mono text-xs' },
    { key: 'product', label: t('pricing::admin.history_index.products') },
    { key: 'price', label: t('pricing::admin.explain_index.selling'), class: 'whitespace-nowrap tabular-nums' },
    { key: 'reason', label: t('pricing::admin.explain_index.reason') },
    { key: 'candidates', label: t('pricing::admin.explain_index.considered') },
];

function search(page = 1, perPage = props.pagination.per_page): void {
    list.visit({ q: q.value, group: group.value, page, per_page: perPage });
}
</script>

<template>
    <div>
        <Head :title="t('pricing::admin.explain_index.title')" />
        <PageHeader :title="t('pricing::admin.explain_index.title')" :subtitle="t('pricing::admin.explain_index.subtitle')" />

        <form class="mb-4 flex flex-wrap gap-2" @submit.prevent="search()">
            <input v-model="q" :class="inputClass" class="max-w-xs" type="search" :placeholder="t('pricing::admin.history_index.sku_product_code_name')" :aria-label="t('pricing::admin.history_index.search_skus')" />
            <div v-if="groups.length" class="w-56"><Select v-model="group" :options="recordOptions(groups)" :empty-label="t('pricing::admin.explain_index.everyone')" :aria-label="t('pricing::admin.explain_index.group')" /></div>
            <button type="submit" :class="secondaryButton">{{ t('pricing::admin.history_index.filter') }}</button>
        </form>

        <DataTable :columns="columns" :rows="rows" :list="list" :row-label="(row) => row.sku" :row-class="() => 'align-top'" :empty-text="t('pricing::admin.explain_index.empty')">
            <template #cell-product="{ row }">{{ row.product ?? '—' }}</template>
            <template #cell-price="{ row }">
                <span class="font-medium">{{ row.price ?? '—' }}</span>
                <s v-if="row.compare_at" class="block text-xs text-slate-500">{{ row.compare_at }}</s>
            </template>
            <template #cell-reason="{ row }">
                <p>{{ row.reason }}</p>
                <p v-for="(excluded, index) in row.excluded" :key="index" class="mt-1 text-xs text-amber-700">{{ excluded }}</p>
            </template>
            <template #cell-candidates="{ row }">
                <ul v-if="row.candidates.length" class="space-y-1">
                    <li v-for="candidate in row.candidates" :key="candidate.code" :class="candidate.selected ? 'font-medium' : 'text-slate-500'">
                        {{ candidate.name }}: <span class="tabular-nums">{{ candidate.amount }}</span>
                        <span class="block text-xs font-normal">{{ candidate.outcome }} · {{ t('pricing::admin.explain_index.priority', { priority: candidate.priority }) }}</span>
                    </li>
                </ul>
                <template v-else>—</template>
            </template>
        </DataTable>
        <Pagination :page="pagination" @change="search" @per-page-change="(size) => search(1, size)" />
    </div>
</template>
