<script setup lang="ts">
import { confirmAction, promptFields } from '@admin/confirm';
import { t } from '@admin/i18n';
import { hasFilters, savedQuery } from '@admin/listFilters';
import type { SavedFilter, SharedProps } from '@admin/types';
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

/**
 * Bộ lọc nhân viên tự lưu cho danh sách đang mở (L116): bấm để mở, × để xoá, "Lưu bộ lọc này" khi danh sách đang lọc và chưa
 * lưu. Lưu ở server theo nhân viên; gồm cả tab và cách sắp xếp, không gồm số trang. Nằm sẵn trong `ListFilterBar`.
 */
const props = defineProps<{
    disabled?: boolean;
    /** Hỏi trước khi rời kết quả đang xem (vd. còn ô chưa lưu); trả `false` thì ở lại. */
    canLeave?: () => Promise<boolean>;
}>();

const page = usePage<SharedProps>();
const saved = computed(() => page.props.savedFilters ?? null);
const current = computed(() => savedQuery(page.url.split('?')[1] ?? ''));
const isActive = (filter: SavedFilter): boolean => savedQuery(filter.query) === current.value;
const canSave = computed(() => hasFilters(current.value) && !saved.value?.items.some(isActive));
const busy = ref(false);
const options = { preserveScroll: true, preserveState: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) };

async function open(filter: SavedFilter): Promise<void> {
    if (isActive(filter) || (props.canLeave && !(await props.canLeave()))) return;
    // Không giữ trạng thái trang: ô lọc nạp lại theo bộ lọc vừa mở.
    router.get(`${page.url.split('?')[0]}?${filter.query}`, {}, { ...options, preserveState: false });
}

async function save(): Promise<void> {
    const values = await promptFields({
        title: t('shared::admin.saved_filters.save'),
        message: t('shared::admin.saved_filters.save_hint'),
        confirmLabel: t('shared::admin.forms.save'),
        fields: [{ key: 'name', label: t('shared::admin.saved_filters.name'), required: true, maxlength: 60, placeholder: t('shared::admin.saved_filters.name_placeholder') }],
    });
    if (values === false || !saved.value) return;
    router.post(saved.value.url, { screen: saved.value.screen, name: values.name, query: current.value }, options);
}

async function remove(filter: SavedFilter): Promise<void> {
    const confirmed = await confirmAction({ title: t('shared::admin.saved_filters.delete_confirm', { name: filter.name }), confirmLabel: t('shared::admin.forms.delete'), tone: 'danger' });
    if (confirmed === false || !saved.value) return;
    router.delete(`${saved.value.url}/${filter.id}`, options);
}
</script>

<template>
    <div v-if="saved && (saved.items.length || canSave)" class="flex flex-wrap items-center gap-1.5 text-sm" data-saved-filters>
        <span v-if="saved.items.length" class="text-slate-500">{{ t('shared::admin.saved_filters.mine') }}</span>
        <span
            v-for="filter in saved.items"
            :key="filter.id"
            class="inline-flex max-w-full items-center rounded-full border pr-1"
            :class="isActive(filter) ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-300 bg-white text-slate-700'"
            :data-saved-filter="filter.name"
        >
            <button type="button" class="min-w-0 truncate py-0.5 pr-1 pl-2.5 font-medium max-sm:py-2" :aria-current="isActive(filter) ? 'page' : undefined" :disabled="disabled || busy" data-saved-filter-open @click="open(filter)">{{ filter.name }}</button>
            <button type="button" class="inline-flex size-5 max-sm:size-9 shrink-0 items-center justify-center rounded-full opacity-70 hover:opacity-100" :aria-label="t('shared::admin.saved_filters.delete', { name: filter.name })" :disabled="busy" data-saved-filter-delete @click="remove(filter)">
                <svg viewBox="0 0 24 24" class="size-3" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg>
            </button>
        </span>
        <button v-if="canSave" type="button" class="font-medium text-slate-700 underline underline-offset-2 hover:text-slate-900 disabled:opacity-50" :disabled="disabled || busy" data-saved-filter-save @click="save">{{ t('shared::admin.saved_filters.save') }}</button>
    </div>
</template>
