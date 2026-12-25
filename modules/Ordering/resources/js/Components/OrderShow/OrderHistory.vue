<script setup lang="ts">
import { t } from '@admin/i18n';
import ActivityTimeline from '@admin/Components/ActivityTimeline.vue';
import { useMoney } from '@admin/money';
import { inputClass, secondaryButton } from '@admin/styles';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { OrderEvent, TimelineEntry } from './types';

/** Lịch sử đơn: ghi chú nội bộ + sự kiện của đơn gộp với mục do module khác góp (thanh toán, vận đơn…). */
const props = defineProps<{
    /** URL của đơn (`…/orders/{id}`). */
    url: string;
    events: OrderEvent[];
    timeline: TimelineEntry[];
    canNote: boolean;
    labels: {
        event_type: Record<string, string>;
        cancellation_reasons: Record<string, string>;
        customer_cancellation_reasons: Record<string, string>;
        status_reasons: Record<string, Record<string, string>>;
    };
}>();

const money = useMoney();

/** Lịch sử: "phí cũ → phí mới". */
function feeChangeText(data: Record<string, unknown>): string {
    return `${money(Number(data.from ?? 0))} → ${money(Number(data.to ?? 0))}`;
}

/** Lịch sử: "SKU × số lượng, SKU × số lượng". */
function linesAddedText(data: Record<string, unknown>): string {
    return ((data.lines ?? []) as Array<{ sku: string; quantity: number }>).map((line) => `${line.sku} × ${line.quantity}`).join(', ');
}

/** Lịch sử: "SKU cũ (nhãn) → SKU mới (nhãn) × số lượng". */
function variantChangeText(data: Record<string, unknown>): string {
    const side = (value: unknown): string => {
        const variant = (value ?? {}) as { sku?: string; label?: string };

        return variant.label ? `${variant.sku} (${variant.label})` : String(variant.sku ?? '');
    };

    return `${side(data.from)} → ${side(data.to)} × ${String(data.quantity ?? '')}`;
}

function eventReasonLabel(
    event: OrderEvent,
): string | null {
    const code = event.data?.reason_code;

    if (
        !event.to ||
        typeof code !== 'string' ||
        ![
            'status_changed',
            'status_overridden',
        ].includes(event.type)
    ) {
        return null;
    }

    if (event.to === 'cancelled') {
        const reasons =
            event.source === 'customer'
                ? props.labels.customer_cancellation_reasons
                : props.labels.cancellation_reasons;

        return reasons[code] ?? code;
    }

    return (
        props.labels.status_reasons[event.to]?.[code] ??
        code
    );
}

/** Lịch sử đơn: sự kiện của đơn + mục do module khác góp (thanh toán, vận đơn…), lọc theo loại trên ActivityTimeline. */
const history = computed(() => [
    ...props.events.map((event, index) => {
        const reasonLabel = eventReasonLabel(event);

        return {
            key: `order-${index}`, source: 'order' as const, kind: event.kind, ts: event.ts ?? 0, day: event.day, time: event.time,
            event, reasonLabel, note: event.reason === reasonLabel ? null : event.reason,
        };
    }),
    ...props.timeline.map((entry, index) => ({ key: `module-${index}`, source: 'module' as const, kind: entry.kind, ts: entry.ts, day: entry.day, time: entry.time, entry })),
]);

const historyKinds = [
    { key: 'status', label: t('ordering::admin.orders_show.history_kinds.status'), tone: 'indigo' as const },
    { key: 'payment', label: t('ordering::admin.orders_show.history_kinds.payment'), tone: 'emerald' as const },
    { key: 'shipping', label: t('ordering::admin.orders_show.history_kinds.shipping'), tone: 'amber' as const },
    { key: 'note', label: t('ordering::admin.orders_show.history_kinds.note'), tone: 'sky' as const },
    { key: 'other', label: t('ordering::admin.orders_show.history_kinds.other'), tone: 'slate' as const },
];

const noteInput = ref<HTMLInputElement | null>(null);

const noteForm = useForm({
    note: '',
});

const canSubmitNote = computed(
    () =>
        !noteForm.processing &&
        !!noteForm.note.trim(),
);

function addNote(): void {
    if (!canSubmitNote.value) return;

    noteForm.post(`${props.url}/notes`, {
        preserveScroll: true,
        onSuccess: () => {
            noteForm.resetAndClearErrors();
        },
    });
}

/** Phím tắt "n" của trang đơn: đưa con trỏ vào ô ghi chú. */
function focusNote(): void {
    noteInput.value?.focus();
}

defineExpose({ focusNote });
</script>

<template>
    <section class="rounded-lg border border-slate-200 bg-white p-4" data-order-history>
        <h2 class="mb-3 font-semibold">{{ t('ordering::admin.orders_show.history') }}</h2>

        <!-- Internal note -->
        <form v-if="canNote" class="mb-4 flex gap-2" @submit.prevent="addNote">
            <input ref="noteInput" v-model="noteForm.note" :class="inputClass" :placeholder="t('ordering::admin.orders_show.internal_note')" :aria-label="t('ordering::admin.orders_show.internal_note')" maxlength="2000" />
            <button type="submit" :class="secondaryButton" :disabled="!canSubmitNote">{{ t('ordering::admin.orders_show.add') }}</button>
        </form>
        <p v-if="noteForm.errors.note" class="-mt-3 mb-4 text-xs text-red-600">{{ noteForm.errors.note }}</p>

        <ActivityTimeline :items="history" :kinds="historyKinds" :label="t('ordering::admin.orders_show.history')">
            <template #item="{ item }">
                <template v-if="item.source === 'order'">
                    <span class="font-medium">{{ labels.event_type[item.event.type] ?? item.event.type }}</span>
                    <span v-if="item.event.to_label"> → {{ item.event.to_label }}</span>
                    <span v-if="item.reasonLabel" class="text-slate-700"> · {{ item.reasonLabel }}</span>
                    <span v-if="item.note" class="text-slate-500"> ({{ item.note }})</span>
                    <span v-if="item.event.actor" class="text-xs text-slate-400"> · {{ item.event.actor }}</span>
                    <p v-if="item.event.type === 'note' && item.event.data" class="mt-0.5 whitespace-pre-line text-slate-700">{{ item.event.data.note }}</p>
                    <p v-if="item.event.type === 'phone_changed' && item.event.data" class="mt-0.5 text-xs tabular-nums text-slate-600" data-phone-history>
                        {{ item.event.data.from }} → {{ item.event.data.to }}
                    </p>
                    <p v-if="item.event.type === 'line_variant_changed' && item.event.data" class="mt-0.5 font-mono text-xs text-slate-600" data-variant-change-history>
                        {{ variantChangeText(item.event.data) }}
                    </p>
                    <p v-if="item.event.type === 'line_replaced' && item.event.data" class="mt-0.5 font-mono text-xs text-slate-600" data-line-replaced-history>
                        {{ variantChangeText(item.event.data) }}
                    </p>
                    <p v-if="item.event.type === 'lines_added' && item.event.data" class="mt-0.5 font-mono text-xs text-slate-600" data-lines-added-history>
                        {{ linesAddedText(item.event.data) }}
                    </p>
                    <p v-if="item.event.type === 'shipping_fee_changed' && item.event.data" class="mt-0.5 text-xs tabular-nums text-slate-600" data-shipping-fee-history>
                        {{ feeChangeText(item.event.data) }}
                    </p>
                </template>
                <template v-else>
                    <span class="font-medium">{{ item.entry.title }}</span>
                    <span v-if="item.entry.detail" class="text-slate-500"> ({{ item.entry.detail }})</span>
                    <span v-if="item.entry.source" class="text-xs text-slate-400"> · {{ item.entry.source }}</span>
                </template>
            </template>
        </ActivityTimeline>
    </section>
</template>
