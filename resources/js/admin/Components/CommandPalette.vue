<script setup lang="ts">
/**
 * Bảng lệnh Ctrl+K / ⌘K (ADR-039, 2026-12-18): gõ để tới trang Admin (mục menu, tab trang con) hoặc mở đơn, sản phẩm,
 * khách… (nhóm do `AdminSearchProvider` của module/plugin góp, theo quyền). ↑/↓ chọn, Enter mở, Ctrl/⌘ + Enter mở tab mới.
 * Gắn một lần trong `AdminLayout`.
 */
import { getJson } from '@admin/http';
import { t } from '@admin/i18n';
import { matchesSearch } from '@admin/search';
import { comboLabel } from '@admin/shortcuts';
import type { SharedProps } from '@admin/types';
import { isMac, useShortcut } from '@admin/useShortcut';
import { router, usePage } from '@inertiajs/vue3';
import { DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle, VisuallyHidden } from 'reka-ui';
import { computed, nextTick, ref, useId, watch } from 'vue';

type Item = { id: string; group: string; label: string; detail: string | null; url: string };
type SearchResponse = {
    pages: Array<{ label: string; url: string; context: string | null }>;
    groups: Array<{ key: string; label: string; results: Array<{ title: string; url: string; subtitle: string | null }> }>;
};

const page = usePage<SharedProps>();
const open = defineModel<boolean>('open', { default: false });
const term = ref('');
const response = ref<SearchResponse | null>(null);
const loading = ref(false);
const failed = ref(false);
const active = ref(0);
const input = ref<HTMLInputElement | null>(null);
const listId = useId();
const mac = isMac();
let timer: ReturnType<typeof setTimeout> | undefined;
let sequence = 0;

const pagesLabel = (): string => t('shared::admin.command_palette.pages');

/** Trang từ menu sidebar — hiện ngay khi chưa có kết quả server (gõ tới đâu lọc tới đó). */
const localPages = computed<Item[]>(() =>
    ((page.props.navigation as Array<{ key: string; label: string; url: string }> | undefined) ?? [])
        .filter((item) => matchesSearch(item.label, term.value))
        .slice(0, 8)
        .map((item) => ({ id: `page:${item.url}`, group: pagesLabel(), label: item.label, detail: null, url: item.url })),
);

const items = computed<Item[]>(() => {
    if (term.value.trim() === '' || response.value === null) return localPages.value;

    return [
        ...response.value.pages.map((item) => ({ id: `page:${item.url}`, group: pagesLabel(), label: item.label, detail: item.context, url: item.url })),
        ...response.value.groups.flatMap((group) => group.results.map((result) => ({ id: `${group.key}:${result.url}`, group: group.label, label: result.title, detail: result.subtitle, url: result.url }))),
    ];
});

/** Nhóm liền nhau để vẽ tiêu đề nhóm; chỉ số tính trên danh sách phẳng cho ↑/↓. */
const sections = computed(() => {
    const result: Array<{ label: string; items: Array<Item & { index: number }> }> = [];
    items.value.forEach((item, index) => {
        const last = result[result.length - 1];
        if (last?.label === item.group) last.items.push({ ...item, index });
        else result.push({ label: item.group, items: [{ ...item, index }] });
    });

    return result;
});

watch(term, (value) => {
    active.value = 0;
    clearTimeout(timer);
    // Bỏ kết quả của từ khoá cũ để Enter không mở nhầm trong lúc chờ máy chủ.
    response.value = null;
    const query = value.trim();
    if (query === '' || !page.props.urls.search) {
        response.value = null;
        loading.value = false;
        return;
    }
    loading.value = true;
    const current = ++sequence;
    timer = setTimeout(async () => {
        try {
            const result = await getJson<SearchResponse>(page.props.urls.search as string, { q: query });
            if (current !== sequence) return;
            response.value = result;
            failed.value = false;
        } catch {
            if (current === sequence) failed.value = true;
        } finally {
            if (current === sequence) loading.value = false;
        }
    }, 200);
});

watch(open, (value) => {
    if (value) {
        term.value = '';
        response.value = null;
        failed.value = false;
        active.value = 0;
        nextTick(() => input.value?.focus());
    }
});
watch(items, () => {
    if (active.value >= items.value.length) active.value = Math.max(0, items.value.length - 1);
});

function move(step: number): void {
    if (items.value.length === 0) return;
    active.value = (active.value + step + items.value.length) % items.value.length;
    nextTick(() => document.getElementById(`${listId}-${active.value}`)?.scrollIntoView({ block: 'nearest' }));
}

function choose(item: Item | undefined, newTab = false): void {
    if (!item) return;
    open.value = false;
    if (newTab) {
        window.open(item.url, '_blank', 'noopener');
    } else {
        router.visit(item.url);
    }
}

useShortcut('mod+k', () => (open.value = !open.value), { label: t('shared::admin.command_palette.open'), group: 'general', inDialogs: true });
</script>

<template>
    <DialogRoot v-model:open="open">
        <DialogPortal>
            <DialogOverlay class="fixed inset-0 z-[60] bg-slate-950/40" />
            <DialogContent
                class="fixed top-[12vh] left-1/2 z-[60] flex max-h-[70vh] w-[calc(100%-2rem)] max-w-xl -translate-x-1/2 flex-col overflow-hidden rounded-lg border border-slate-200 bg-white shadow-2xl focus:outline-none"
                data-command-palette
                @open-auto-focus.prevent
            >
                <VisuallyHidden>
                    <DialogTitle>{{ t('shared::admin.command_palette.title') }}</DialogTitle>
                    <DialogDescription>{{ t('shared::admin.command_palette.description') }}</DialogDescription>
                </VisuallyHidden>
                <input
                    ref="input"
                    v-model="term"
                    type="text"
                    enterkeyhint="search"
                    role="combobox"
                    aria-autocomplete="list"
                    :aria-expanded="items.length > 0"
                    :aria-controls="listId"
                    :aria-activedescendant="items.length ? `${listId}-${active}` : undefined"
                    :aria-label="t('shared::admin.command_palette.title')"
                    :placeholder="t('shared::admin.command_palette.placeholder')"
                    class="w-full border-b border-slate-200 px-4 py-3 text-base outline-none placeholder:text-slate-400"
                    autocomplete="off"
                    spellcheck="false"
                    @keydown.down.prevent="move(1)"
                    @keydown.up.prevent="move(-1)"
                    @keydown.enter.prevent="choose(items[active], $event.ctrlKey || $event.metaKey)"
                />
                <div :id="listId" role="listbox" class="min-h-0 flex-1 overflow-y-auto p-1" :aria-busy="loading || undefined">
                    <div v-for="section in sections" :key="section.label" role="group" :aria-label="section.label">
                        <div class="px-3 pt-2 pb-1 text-[11px] font-medium tracking-[0.08em] text-slate-500 uppercase" aria-hidden="true">{{ section.label }}</div>
                        <div
                            v-for="item in section.items"
                            :id="`${listId}-${item.index}`"
                            :key="item.id"
                            role="option"
                            :aria-selected="item.index === active"
                            class="flex cursor-pointer items-baseline gap-3 rounded px-3 py-2 text-sm"
                            :class="item.index === active ? 'bg-indigo-50 text-indigo-900' : 'text-slate-700'"
                            data-palette-item
                            @mousemove="active = item.index"
                            @click="choose(item, $event.ctrlKey || $event.metaKey)"
                        >
                            <span class="min-w-0 truncate font-medium">{{ item.label }}</span>
                            <span v-if="item.detail" class="min-w-0 truncate text-xs text-slate-500">{{ item.detail }}</span>
                        </div>
                    </div>
                    <p v-if="!items.length" class="px-3 py-6 text-center text-sm text-slate-500" role="status">
                        {{ loading ? t('shared::admin.command_palette.searching') : failed ? t('shared::admin.command_palette.failed') : t('shared::admin.command_palette.no_results') }}
                    </p>
                </div>
                <!-- Gợi ý phím: bỏ trên màn hình nhỏ/cảm ứng (không có bàn phím vật lý). -->
                <div class="flex flex-wrap gap-x-4 gap-y-1 border-t border-slate-200 bg-slate-50 px-4 py-2 text-xs text-slate-500 max-md:hidden pointer-coarse:hidden" aria-hidden="true" data-command-palette-hints>
                    <span>↑↓ {{ t('shared::admin.command_palette.hint_select') }}</span>
                    <span>↵ {{ t('shared::admin.command_palette.hint_open') }}</span>
                    <span>{{ comboLabel('mod+enter', mac) }} {{ t('shared::admin.command_palette.hint_new_tab') }}</span>
                    <span>{{ comboLabel('escape', mac) }} {{ t('shared::admin.command_palette.hint_close') }}</span>
                    <span class="ml-auto">? {{ t('shared::admin.shortcuts.title') }}</span>
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
