<script lang="ts">
/** Một mục của dòng thời gian: `day`/`time` đã định dạng theo giờ cửa hàng (server), `ts` để sắp xếp. */
export type TimelineItem = { key: string; kind: string; ts: number; day: string; time: string };
</script>

<script setup lang="ts" generic="T extends TimelineItem">
import { t } from '@admin/i18n';
import { computed, ref } from 'vue';

/**
 * Dòng thời gian trên trang chi tiết (lịch sử đơn…): mới nhất trước, nhóm theo ngày, lọc theo loại. Nút lọc chỉ hiện
 * loại có mục; nội dung mỗi mục vẽ qua slot `item`.
 */

const props = defineProps<{
    items: T[];
    /** Loại theo thứ tự nút lọc; `tone` tô chấm của mục. */
    kinds: Array<{ key: string; label: string; tone?: 'indigo' | 'emerald' | 'amber' | 'sky' | 'slate' }>;
    label: string;
}>();

defineSlots<{ item(props: { item: T }): unknown }>();

const tones: Record<string, string> = { indigo: 'bg-indigo-500', emerald: 'bg-emerald-500', amber: 'bg-amber-500', sky: 'bg-sky-500', slate: 'bg-slate-400' };
const filter = ref('all');

const counts = computed(() => {
    const result: Record<string, number> = {};
    for (const item of props.items) result[item.kind] = (result[item.kind] ?? 0) + 1;

    return result;
});
const filters = computed(() => props.kinds.filter((kind) => counts.value[kind.key]));
const dotClass = computed(() => Object.fromEntries(props.kinds.map((kind) => [kind.key, tones[kind.tone ?? 'slate']])));

/** Ngày mới nhất trước; trong ngày, mục mới nhất trước (cùng giây: mục đứng sau trong danh sách gốc là mới hơn). */
const days = computed(() => {
    const visible = props.items
        .map((item, index) => ({ item, index }))
        .filter(({ item }) => filter.value === 'all' || item.kind === filter.value)
        .sort((a, b) => b.item.ts - a.item.ts || b.index - a.index);
    const groups: Array<{ day: string; items: T[] }> = [];
    for (const { item } of visible) {
        const last = groups[groups.length - 1];
        if (last?.day === item.day) last.items.push(item);
        else groups.push({ day: item.day, items: [item] });
    }

    return groups;
});

function chipClass(active: boolean): string {
    return active ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:text-slate-900';
}
</script>

<template>
    <div data-activity-timeline>
        <div v-if="filters.length > 1" class="mb-4 flex flex-wrap gap-1.5" role="group" :aria-label="t('shared::admin.timeline.filter', { label })">
            <button type="button" class="rounded-full border px-2.5 py-0.5 text-xs font-medium max-sm:px-3 max-sm:py-2" :class="chipClass(filter === 'all')" :aria-pressed="filter === 'all'" @click="filter = 'all'">
                {{ t('shared::admin.timeline.all') }} <span class="tabular-nums opacity-70">{{ items.length }}</span>
            </button>
            <button
                v-for="kind in filters"
                :key="kind.key"
                type="button"
                class="rounded-full border px-2.5 py-0.5 text-xs font-medium max-sm:px-3 max-sm:py-2"
                :class="chipClass(filter === kind.key)"
                :aria-pressed="filter === kind.key"
                :data-timeline-filter="kind.key"
                @click="filter = kind.key"
            >
                {{ kind.label }} <span class="tabular-nums opacity-70">{{ counts[kind.key] }}</span>
            </button>
        </div>

        <p v-if="!days.length" class="text-sm text-slate-500">{{ t('shared::admin.timeline.empty') }}</p>
        <ol v-else class="space-y-4" :aria-label="label">
            <li v-for="group in days" :key="group.day">
                <h3 class="mb-2 text-xs font-medium text-slate-500">{{ group.day }}</h3>
                <ol class="space-y-3 border-l border-slate-200 pl-4">
                    <li v-for="item in group.items" :key="item.key" class="relative text-sm" :data-timeline-kind="item.kind">
                        <span class="absolute top-1.5 -left-[21px] size-2.5 rounded-full ring-2 ring-white" :class="dotClass[item.kind] ?? tones.slate" aria-hidden="true" />
                        <span class="mr-1.5 text-xs text-slate-400 tabular-nums">{{ item.time }}</span>
                        <slot name="item" :item="item" />
                    </li>
                </ol>
            </li>
        </ol>
    </div>
</template>
