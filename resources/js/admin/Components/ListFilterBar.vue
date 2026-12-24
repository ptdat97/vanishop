<script setup lang="ts">
import { t } from '@admin/i18n';
import type { ListQuery } from '@admin/list';
import type { FilterChip } from '@admin/listFilters';
import SavedFilters from './SavedFilters.vue';

/**
 * Thanh lọc danh sách Admin dùng chung (L99): slot mặc định chứa ô tìm (đặt đầu tiên) và các bộ lọc của trang; Enter trong ô
 * hoặc nút submit của trang → `submit`. Dưới thanh: chip các bộ lọc đang áp (`filterChips`/`extensionChips` từ
 * `@admin/listFilters`, lấy theo giá trị server đã áp) — bấm × → `remove(key)`, trang xoá bộ lọc đó rồi tải lại — và một nút
 * "Xoá bộ lọc" (`list.clear()`, giữ sắp xếp/số dòng/`keep`; trang cần hỏi trước — vd. còn ô chưa lưu — truyền `@clear`).
 * Dưới cùng là bộ lọc nhân viên tự lưu (`SavedFilters`, L116); trang có dữ liệu chưa lưu truyền `canLeave` để hỏi trước.
 * Không đặt nút xoá bộ lọc riêng trên trang.
 */
const props = defineProps<{
    list: Pick<ListQuery, 'clear' | 'loading'>;
    chips: FilterChip[];
    onClear?: () => void;
    canLeave?: () => Promise<boolean>;
}>();
const emit = defineEmits<{ submit: []; remove: [key: string] }>();
</script>

<template>
    <form class="mb-3 space-y-2" data-list-filters @submit.prevent="emit('submit')">
        <div class="flex flex-wrap items-center gap-2">
            <slot />
        </div>
        <div v-if="chips.length" class="flex flex-wrap items-center gap-1.5 text-sm" data-filter-chips>
            <span class="text-slate-500">{{ t('shared::admin.list_filter_bar.active') }}</span>
            <span v-for="chip in chips" :key="chip.key" class="inline-flex max-w-full items-center gap-1 rounded-full border border-slate-200 bg-white py-0.5 pr-1 pl-2.5" :data-filter-chip="chip.key">
                <span class="min-w-0 truncate">{{ chip.label }}: <strong class="font-medium">{{ chip.value }}</strong></span>
                <button
                    type="button"
                    class="inline-flex size-5 max-sm:size-9 shrink-0 items-center justify-center rounded-full text-slate-500 hover:bg-slate-100 hover:text-slate-900 disabled:opacity-50"
                    :disabled="list.loading.value"
                    :aria-label="t('shared::admin.list_filter_bar.remove', { label: chip.label })"
                    @click="emit('remove', chip.key)"
                >
                    <svg viewBox="0 0 24 24" class="size-3" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg>
                </button>
            </span>
            <button type="button" class="ml-1 font-medium text-slate-700 underline underline-offset-2 hover:text-slate-900 disabled:opacity-50" :disabled="list.loading.value" data-filter-clear @click="props.onClear ? props.onClear() : list.clear()">
                {{ t('shared::admin.list_filter_bar.clear') }}
            </button>
        </div>
        <SavedFilters :disabled="list.loading.value" :can-leave="canLeave" />
    </form>
</template>
