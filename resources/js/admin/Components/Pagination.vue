<script setup lang="ts">
import { t } from '@admin/i18n';
import { PaginationEllipsis, PaginationList, PaginationListItem, PaginationNext, PaginationPrev, PaginationRoot } from 'reka-ui';
import ArrowIcon from '@admin/Components/ArrowIcon.vue';
import Select from '@admin/Components/Select.vue';
import { actionFocusClass } from '@admin/styles';
import type { ListPageProps } from '@admin/types';
import { computed } from 'vue';

/** Phân trang server-side; khoảng kết quả được truyền từ paginator để không phải ước lượng. */
/**
 * Phân trang danh sách Admin. Danh sách chính truyền `page` = props `ListPage::props()` của server (trang, tổng, số dòng/trang
 * và lựa chọn); danh sách phụ (popup, thư viện ảnh) truyền từng prop. `change` = trang mới, `perPageChange` = số dòng mới.
 */
const props = defineProps<{
    page?: ListPageProps;
    current?: number;
    last?: number;
    from?: number | null;
    to?: number | null;
    total?: number;
    perPage?: number;
    perPageOptions?: number[];
    compact?: boolean;
}>();
const emit = defineEmits<{ change: [page: number]; perPageChange: [perPage: number] }>();

const current = computed(() => props.page?.current ?? props.current ?? 1);
const last = computed(() => props.page?.last ?? props.last ?? 1);
const from = computed(() => props.page?.from ?? props.from);
const to = computed(() => props.page?.to ?? props.to);
const total = computed(() => props.page?.total ?? props.total);
const perPage = computed(() => props.page?.per_page ?? props.perPage);
const perPageOptions = computed(() => props.page?.per_page_options ?? props.perPageOptions);

const item = `${actionFocusClass} min-w-9 rounded-md border px-3 py-1.5 text-sm`;
const inactiveItem = 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-40';
const perPageChoices = computed(() => (perPageOptions.value ?? []).map((value) => ({ value, label: t('shared::admin.pagination.per_page_option', { value }) })));
</script>

<template>
    <div v-if="last > 1 || total !== undefined" class="flex flex-wrap items-center justify-between gap-3" :class="{ 'mt-4': !compact }">
        <div v-if="total !== undefined || (perPage !== undefined && perPageOptions?.length)" class="flex flex-wrap items-center gap-4">
            <p v-if="total !== undefined" class="text-sm text-slate-500" aria-live="polite">
                <template v-if="total === 0">{{ t('shared::admin.pagination.no_results') }}</template>
                <template v-else>{{ t('shared::admin.pagination.showing_from_total_results', { from: from ?? '—', to: to ?? '—', total }) }}</template>
            </p>
            <label v-if="perPage !== undefined && perPageOptions?.length" class="flex items-center gap-2 text-sm text-slate-600">
                <span>{{ t('shared::admin.pagination.rows') }}</span>
                <div class="w-32">
                    <Select :model-value="perPage" :options="perPageChoices" :aria-label="t('shared::admin.pagination.rows_per_page')" @change="emit('perPageChange', $event)" />
                </div>
            </label>
        </div>
        <nav v-if="last > 1" :class="{ 'ml-auto': !compact }" :aria-label="t('shared::admin.pagination.list_pagination')">
            <PaginationRoot :page="current" :total="last" :items-per-page="1" :sibling-count="1" show-edges @update:page="emit('change', $event)">
                <PaginationList v-slot="{ items }" class="flex flex-wrap items-center gap-1">
                    <PaginationPrev :class="[item, inactiveItem]" :aria-label="t('shared::admin.pagination.previous_page')"><ArrowIcon name="chevron-left" class="mx-auto my-0.5 size-4" /></PaginationPrev>
                    <template v-for="(entry, index) in items" :key="index">
                        <PaginationListItem
                            v-if="entry.type === 'page'"
                            :value="entry.value"
                            :class="[item, entry.value === current ? 'border-slate-900 bg-slate-900 text-white' : inactiveItem]"
                        >
                            {{ entry.value }}
                        </PaginationListItem>
                        <PaginationEllipsis v-else :index="index" class="px-2 text-slate-400">…</PaginationEllipsis>
                    </template>
                    <PaginationNext :class="[item, inactiveItem]" :aria-label="t('shared::admin.pagination.next_page')"><ArrowIcon name="chevron-right" class="mx-auto my-0.5 size-4" /></PaginationNext>
                </PaginationList>
            </PaginationRoot>
        </nav>
    </div>
</template>
