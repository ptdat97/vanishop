<script setup lang="ts">
import DataTable, { type DataTableColumn } from '@admin/Components/DataTable.vue';
import { t } from '@admin/i18n';
import { useMoney } from '@admin/money';
import { computed } from 'vue';

/*
 * Decision trace của đơn (0.5.198): vì sao dòng có giá bán này, khuyến mãi nào bị kẹp trần giảm hoặc bị mã độc quyền thay
 * thế, chốt chặn checkout có cắt giảm giá không. Số liệu chụp lúc đặt (PriceBreakdown::toArray(withTrace: true)).
 */

type Candidate = { price_list_code: string; type: string; priority: number; amount: number; compare_at: number | null; outcome: string };
type LineTrace = {
    order_line_id: number;
    sku: string;
    price: {
        strategy: string;
        reason: string;
        candidates: Candidate[];
        excluded: Array<{ price_list_code: string; reason: string }>;
        adjustment: { by: string; original_amount: number; original_compare_at: number | null } | null;
    } | null;
    guard: { requested: number; allowed: number } | null;
};
type Promotion = {
    promotion_id: number;
    name: string;
    code: string | null;
    amount: number;
    requested_amount?: number | null;
    displaced?: Array<{ promotion_id: number; name: string; amount: number }>;
};

type Skipped = { promotion_id: number; name: string; reason: string; requested_amount: number };

const props = withDefaults(defineProps<{ lines: LineTrace[]; promotions: Promotion[]; skipped?: Skipped[] }>(), { skipped: () => [] });
const money = useMoney();

const explainedPromotions = computed(() => props.promotions.filter((promotion) => promotion.requested_amount != null || (promotion.displaced ?? []).length > 0));
const candidateColumns: DataTableColumn[] = [
    { key: 'price_list_code', label: t('ordering::admin.pricing_trace.price_list'), class: 'font-mono' },
    { key: 'priority', label: t('ordering::admin.pricing_trace.priority'), align: 'right' },
    { key: 'amount', label: t('ordering::admin.pricing_trace.price'), align: 'right' },
    { key: 'outcome', label: t('ordering::admin.pricing_trace.result'), align: 'right' },
];
const winner = (line: LineTrace): Candidate | undefined => line.price?.candidates.find((candidate) => candidate.outcome === 'selected');
</script>

<template>
    <details v-if="lines.length || explainedPromotions.length || skipped.length" class="border-t border-slate-100 px-4 py-2 text-xs text-slate-600" data-pricing-trace>
        <summary class="cursor-pointer">{{ t('ordering::admin.pricing_trace.title') }}</summary>

        <div class="mt-2 space-y-3">
            <section v-for="line in lines" :key="line.order_line_id" class="space-y-1" :data-pricing-trace-line="line.sku">
                <p class="font-mono font-medium text-slate-800">{{ line.sku }}</p>

                <p v-if="line.price" data-pricing-trace-reason>
                    {{ t(`ordering::admin.pricing_trace.reason.${line.price.reason}`, { list: winner(line)?.price_list_code ?? line.price.strategy }) }}
                </p>

                <DataTable v-if="line.price && line.price.candidates.length > 1" bare :columns="candidateColumns" :rows="line.price.candidates"
                    :row-key="(candidate) => candidate.price_list_code" :row-label="(candidate) => candidate.price_list_code"
                    :row-class="(candidate) => (candidate.outcome === 'selected' ? 'font-medium text-slate-800' : undefined)">
                    <template #cell-amount="{ row }">{{ money(row.amount) }}</template>
                    <template #cell-outcome="{ row }">{{ t(`ordering::admin.pricing_trace.outcome.${row.outcome}`) }}</template>
                </DataTable>

                <p v-for="excluded in line.price?.excluded ?? []" :key="excluded.price_list_code">
                    {{ t(`ordering::admin.pricing_trace.excluded.${excluded.reason}`, { list: excluded.price_list_code }) }}
                </p>

                <p v-if="line.price?.adjustment" data-pricing-trace-adjustment>
                    {{ t(`ordering::admin.pricing_trace.adjusted.${line.price.adjustment.by}`, { amount: money(line.price.adjustment.original_amount) }) }}
                </p>

                <p v-if="line.guard" data-pricing-trace-guard>
                    {{ t('ordering::admin.pricing_trace.guard', { requested: money(line.guard.requested), allowed: money(line.guard.allowed) }) }}
                </p>
            </section>

            <section v-for="promotion in explainedPromotions" :key="promotion.promotion_id" class="space-y-1" :data-pricing-trace-promotion="promotion.promotion_id">
                <p class="font-medium text-slate-800">
                    {{ promotion.name }}<span v-if="promotion.code" class="font-mono"> ({{ promotion.code }})</span>
                </p>
                <p v-if="promotion.requested_amount != null">
                    {{ t('ordering::admin.pricing_trace.capped', { requested: money(promotion.requested_amount), applied: money(promotion.amount) }) }}
                </p>
                <p v-if="(promotion.displaced ?? []).length">
                    {{ t('ordering::admin.pricing_trace.displaced', { promotions: (promotion.displaced ?? []).map((displaced) => `${displaced.name} (−${money(displaced.amount)})`).join(', ') }) }}
                </p>
            </section>

            <p v-for="promotion in skipped" :key="`skipped-${promotion.promotion_id}`" :data-pricing-trace-skipped="promotion.promotion_id">
                {{ t(`ordering::admin.pricing_trace.skipped.${promotion.reason}`, { name: promotion.name, amount: money(promotion.requested_amount) }) }}
            </p>
        </div>
    </details>
</template>
