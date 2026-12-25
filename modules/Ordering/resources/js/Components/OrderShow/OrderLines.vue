<script setup lang="ts">
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import FormField from '@admin/Components/FormField.vue';
import MoneyText from '@admin/Components/MoneyText.vue';
import Select from '@admin/Components/Select.vue';
import { useAdminForm, useLeaveGuard } from '@admin/forms';
import { useMoney } from '@admin/money';
import { compactButton, dangerButton, inputClass, secondaryButton } from '@admin/styles';
import { computed, watch } from 'vue';
import PricingTrace from '../PricingTrace.vue';
import type { OrderLine, OrderView } from './types';

/** Dòng hàng của đơn (đổi size/màu, huỷ một phần) và bảng giá: giá niêm yết → giảm → phí → tổng, truy vết khuyến mãi. */
const props = defineProps<{
    /** URL của đơn (`…/orders/{id}`). */
    url: string;
    order: OrderView;
    /** Tên bảng giá theo mã. */
    priceListNames: Record<string, string>;
    can: {
        change_variant: boolean;
        change_shipping_fee: boolean;
        add_lines: boolean;
        replace_line: boolean;
    };
}>();

const emit = defineEmits<{
    changeVariant: [line: OrderLine];
    changeShippingFee: [];
    /** Có `line`: thêm số lượng cho SKU của dòng đó. */
    addLines: [line?: OrderLine];
    replaceLine: [line: OrderLine];
}>();

/** "Mã giảm giá: Giảm 50k"; tên khuyến mãi đã tự mở đầu bằng nhãn (mã tạo từ plugin) thì không lặp nhãn. */
function promotionTitle(promotion: { voucher: boolean; name: string }): string {
    const label = t(promotion.voucher ? 'ordering::admin.orders_show.discount_code' : 'ordering::admin.orders_show.promotion');

    return promotion.name.startsWith(`${label}:`) ? promotion.name : `${label}: ${promotion.name}`;
}

/** Đang huỷ một phần: nút mở ở đầu trang, form ở cuối bảng dòng hàng. */
const cancellingLines = defineModel<boolean>('cancelling', { required: true });

const money = useMoney();

function openVariantChange(line: OrderLine): void {
    emit('changeVariant', line);
}

function cancelLinesData() {
    return {
        lines: Object.fromEntries(
            props.order.lines.map((line) => [
                line.id,
                0,
            ]),
        ) as Record<number, number>,
        reason: '',
        cause: 'shop',
        lock_version: props.order.lockVersion,
    };
}

const {
    form: cancelLinesForm,
    save: submitCancelLines,
} = useAdminForm(cancelLinesData(), {
    leaveGuard: false,
    lockVersion: () => props.order.lockVersion,
});

const causeOptions = [
    {
        value: 'shop',
        label: t(
            'ordering::admin.orders_show.store_error_out_stock_wrong',
        ),
    },
    {
        value: 'customer',
        label: t(
            'ordering::admin.orders_show.customer_asked_remove_items',
        ),
    },
];

const remainingQuantities = computed(() =>
    new Map(
        props.order.lines.map((line) => [
            line.id,
            line.quantity, // đã trừ phần huỷ
        ]),
    ),
);

const cancelTotal = computed(() =>
    Object.values(cancelLinesForm.lines).reduce(
        (sum, quantity) =>
            sum + Number(quantity || 0),
        0,
    ),
);

const validCancelQuantities = computed(() =>
    Object.entries(cancelLinesForm.lines).every(
        ([id, quantity]) => {
            const value = Number(quantity);
            const maximum = remainingQuantities.value.get(
                Number(id),
            );

            return (
                maximum !== undefined &&
                Number.isInteger(value) &&
                value >= 0 &&
                value <= maximum
            );
        },
    ),
);

const canSubmitCancelLines = computed(
    () =>
        !cancelLinesForm.processing &&
        cancelTotal.value > 0 &&
        validCancelQuantities.value &&
        !!cancelLinesForm.reason.trim(),
);

watch(cancellingLines, (open) => {
    if (!open) return;

    cancelLinesForm.defaults(cancelLinesData());
    cancelLinesForm.reset();
    cancelLinesForm.clearErrors();
});

function cancelLines(): void {
    if (!canSubmitCancelLines.value) return;

    submitCancelLines(
        'post',
        `${props.url}/cancel-lines`,
        {
            preserveScroll: true,
            onSuccess: () => {
                cancellingLines.value = false;
            },
        },
    );
}

function closeCancelLines(): void {
    if (cancelLinesForm.processing) return;

    cancellingLines.value = false;
    cancelLinesForm.clearErrors();
}

const lineColumns = computed(() => [
    {
        key: 'name',
        label: t('ordering::admin.orders_show.products'),
    },
    {
        key: 'quantity',
        label: 'SL',
    },
    ...(cancellingLines.value
        ? [
            {
                key: 'cancel',
                label: t(
                    'ordering::admin.orders_show.cancel',
                ),
            },
        ]
        : []),
    {
        key: 'unit_amount',
        label: t(
            'ordering::admin.orders_show.unit_price',
        ),
    },
    {
        key: 'discount_amount',
        label: t(
            'ordering::admin.orders_show.reduce',
        ),
    },
    {
        key: 'total_amount',
        label: t(
            'ordering::admin.orders_show.amount',
        ),
        align: 'right' as const,
    },
]);


useLeaveGuard(() => cancellingLines.value && cancelLinesForm.isDirty);
</script>

<template>
    <section class="rounded-lg border border-slate-200 bg-white">
        <DataTable :columns="lineColumns" :rows="order.lines" :row-key="(line) => line.id" bare>
            <template #cell-name="{ row }">
                {{ row.name }}

                <div class="font-mono text-xs text-slate-400">
                    {{ row.sku }}

                    <template v-if="row.variant_label">
                        · {{ row.variant_label }}
                    </template>
                </div>

                <ul v-if="row.components.length" class="mt-1 space-y-0.5 border-l-2 border-slate-200 pl-2 text-xs text-slate-600" data-set-components>
                    <li v-for="item in row.components" :key="item.variant_id">
                        {{ item.quantity }} × {{ item.name }} <span class="font-mono text-slate-400">{{ item.sku }}<template v-if="item.variant"> · {{ item.variant }}</template></span>
                    </li>
                </ul>

                <template v-for="(values, plugin) in row.options" :key="plugin">
                    <div v-for="(value, field) in values" :key="field" class="text-xs text-amber-700">
                        {{ field }}: {{ value }}
                    </div>
                </template>

                <button v-if="can.change_variant && row.quantity > 0" type="button"
                    class="mt-1 text-xs text-indigo-600 hover:underline" :data-change-variant="row.id"
                    @click="openVariantChange(row)">
                    {{ t('ordering::admin.orders_show.change_variant') }}
                </button>
                <button v-if="can.replace_line && row.quantity > 0" type="button"
                    class="ml-3 mt-1 text-xs text-indigo-600 hover:underline" :data-replace-line="row.id"
                    @click="emit('replaceLine', row)">
                    {{ t('ordering::admin.orders_show.replace_line') }}
                </button>
                <button v-if="can.add_lines && row.quantity > 0" type="button"
                    class="ml-3 mt-1 text-xs text-indigo-600 hover:underline" :data-add-more="row.id"
                    @click="emit('addLines', row)">
                    {{ t('ordering::admin.orders_show.add_lines_more') }}
                </button>
            </template>

            <template #cell-quantity="{ row }">
                {{ row.quantity }}

                <div v-if="row.cancelled_quantity" class="text-xs text-red-600">
                    {{
                        t(
                            'ordering::admin.orders_show.cancelled_cancelled_quantity',
                            {
                                cancelled_quantity:
                                    row.cancelled_quantity,
                            },
                        )
                    }}
                </div>
            </template>

            <template #cell-cancel="{ row }">
                <input v-model.number="cancelLinesForm.lines[row.id]
                    " type="number" min="0" step="1" :max="remainingQuantities.get(
                        row.id,
                    ) ?? 0
                        " :class="[inputClass, 'w-20']" :aria-label="t(
                        'ordering::admin.orders_show.quantity_cancel_sku',
                        { sku: row.sku },
                    )
                        " />
            </template>

            <template #cell-unit_amount="{ row }">
                <MoneyText :amount="row.unit_amount" />

                <div v-if="row.compare_at_amount" class="text-xs text-slate-400 line-through">
                    <MoneyText :amount="row.compare_at_amount" />
                </div>
            </template>

            <template #cell-discount_amount="{ row }">
                <MoneyText v-if="row.discount_amount" :amount="-row.discount_amount" />

                <template v-else>—</template>
            </template>

            <template #cell-total_amount="{ row }">
                <MoneyText :amount="row.total_amount" />
            </template>
        </DataTable>

        <div v-if="can.add_lines && !cancellingLines" class="border-t border-slate-100 px-4 py-2">
            <button type="button" :class="compactButton" data-add-lines @click="emit('addLines')">{{ t('ordering::admin.orders_show.add_lines') }}</button>
        </div>

        <!-- Partial cancellation -->
        <form v-if="cancellingLines"
            class="flex flex-wrap items-end gap-3 border-t border-slate-100 bg-red-50/40 p-4 text-sm"
            @submit.prevent="cancelLines">
            <FormField :label="t(
                'ordering::admin.orders_show.cause',
            )
                " :error="cancelLinesForm.errors.cause
                    " class="min-w-56">
                <Select v-model="cancelLinesForm.cause" :options="causeOptions" />
            </FormField>

            <FormField :label="t(
                'ordering::admin.orders_show.reason_partial_cancellation',
            )
                " :error="cancelLinesForm.errors.reason
                    " class="min-w-64 flex-1" required>
                <input v-model="cancelLinesForm.reason
                    " :class="inputClass" maxlength="255" required :placeholder="t(
                        'ordering::admin.orders_show.size_m_out_stock',
                    )
                        " />
            </FormField>

            <button type="submit" :class="dangerButton" :disabled="!canSubmitCancelLines
                ">
                {{
                    t(
                        'ordering::admin.orders_show.cancel_cancel_total_items',
                        {
                            cancel_total:
                                cancelTotal,
                        },
                    )
                }}
            </button>

            <button type="button" :class="secondaryButton" :disabled="cancelLinesForm.processing
                " @click="closeCancelLines">
                {{
                    t(
                        'ordering::admin.orders_show.never_mind',
                    )
                }}
            </button>

            <p v-if="!validCancelQuantities" class="w-full text-xs text-red-600">
                {{ t('ordering::admin.orders_show.cancel_quantity_invalid') }}
            </p>

            <p class="w-full text-xs text-slate-500">
                {{
                    t(
                        'ordering::admin.orders_show.cancelled_amount_cod_reduces_amount',
                    )
                }}

                <template v-if="
                    cancelLinesForm.cause ===
                    'customer'
                ">
                    {{
                        t(
                            'ordering::admin.orders_show.customer_removed_items_promotions_remaining',
                        )
                    }}
                </template>

                <template v-else>
                    {{
                        t(
                            'ordering::admin.orders_show.store_error_customer_keeps_their',
                        )
                    }}
                </template>
            </p>
        </form>

        <!-- Pricing -->
        <dl class="space-y-1 border-t border-slate-100 p-4 text-sm">
            <div class="flex justify-between gap-3 text-slate-600">
                <dt>
                    {{
                        t(
                            'ordering::admin.orders_show.list_price',
                        )
                    }}
                </dt>
                <dd>
                    {{
                        money(
                            order.pricing.list_amount,
                        )
                    }}
                </dd>
            </div>

            <div v-if="order.pricing.markdown" class="flex justify-between gap-3 text-slate-600">
                <dt>
                    {{
                        t(
                            'ordering::admin.orders_show.sale_discount',
                        )
                    }}

                    <span v-if="
                        order.pricing.price_lists
                            .length
                    " class="text-xs">
                        ({{
                            order.pricing.price_lists
                                .map(
                                    (list) =>
                                        priceListNames[list.code] ?? list.code,
                                )
                                .join(', ')
                        }})
                    </span>
                </dt>

                <dd>
                    -{{
                        money(
                            order.pricing.markdown,
                        )
                    }}
                </dd>
            </div>

            <div class="flex justify-between gap-3">
                <dt>
                    {{
                        t(
                            'ordering::admin.orders_show.subtotal',
                        )
                    }}
                </dt>
                <dd>
                    {{
                        money(
                            order.pricing.subtotal,
                        )
                    }}
                </dd>
            </div>

            <div v-for="promotion in order.pricing.promotions" :key="promotion.promotion_id"
                class="flex justify-between gap-3 text-slate-600">
                <dt>
                    {{ promotionTitle(promotion) }}

                    <span v-if="promotion.code" class="font-mono">
                        ({{ promotion.code }})
                    </span>
                </dt>

                <dd>
                    -{{ money(promotion.amount) }}
                </dd>
            </div>

            <div v-if="
                order.pricing.other_discount
            " class="flex justify-between gap-3 text-slate-600">
                <dt>
                    {{
                        t(
                            'ordering::admin.orders_show.other_discount',
                        )
                    }}
                </dt>

                <dd>
                    -{{
                        money(
                            order.pricing.other_discount,
                        )
                    }}
                </dd>
            </div>

            <div class="flex justify-between gap-3">
                <dt>
                    {{
                        t(
                            'ordering::admin.orders_show.shipping_fee_label',
                            {
                                label:
                                    order.shippingMethod
                                        .label,
                            },
                        )
                    }}

                    <button v-if="can.change_shipping_fee" type="button" class="ml-1 text-xs text-indigo-600 hover:underline"
                        data-change-shipping-fee @click="emit('changeShippingFee')">
                        {{ t('ordering::admin.orders_show.change_shipping_fee') }}
                    </button>
                </dt>

                <dd>
                    {{
                        money(
                            order.amounts.shipping,
                        )
                    }}
                </dd>
            </div>

            <div
                v-for="(fee, index) in order.fees"
                :key="`fee-${index}`"
                class="flex justify-between gap-3"
                data-order-fee
            >
                <dt>{{ fee.label }}</dt>

                <dd>{{ money(fee.amount) }}</dd>
            </div>

            <div class="flex justify-between gap-3 font-semibold">
                <dt>
                    {{
                        t(
                            'ordering::admin.orders_show.total',
                        )
                    }}
                </dt>

                <dd>
                    {{
                        money(
                            order.amounts.total,
                        )
                    }}
                </dd>
            </div>

            <div v-if="order.amounts.due_on_delivery > 0 && order.amounts.due_on_delivery !== order.amounts.total"
                class="flex justify-between gap-3 font-medium text-amber-700" data-due-on-delivery>
                <dt>{{ t('ordering::admin.orders_show.due_on_delivery') }}</dt>

                <dd>{{ money(order.amounts.due_on_delivery) }}</dd>
            </div>

            <div class="flex justify-between gap-3 text-xs text-slate-500">
                <dt>
                    {{
                        t(
                            'ordering::admin.orders_show.which_vat',
                        )
                    }}
                </dt>

                <dd>
                    {{
                        money(
                            order.amounts.tax,
                        )
                    }}
                </dd>
            </div>
        </dl>

        <PricingTrace :lines="order.pricing.line_traces ?? []" :promotions="order.pricing.promotions" :skipped="order.pricing.skipped_promotions ?? []" :price-list-names="priceListNames" />

        <!-- Adjustments -->
        <details v-if="order.adjustments.length"
            class="border-t border-slate-100 px-4 py-2 text-xs text-slate-600">
            <summary class="cursor-pointer">
                {{
                    t(
                        'ordering::admin.orders_show.adjustment_history_count',
                        {
                            count:
                                order.adjustments.length,
                        },
                    )
                }}
            </summary>

            <div v-for="(adjustment, index) in order.adjustments" :key="index"
                class="mt-1 flex justify-between gap-3">
                <span>
                    {{ adjustment.label }}

                    <span v-if="adjustment.code" class="font-mono">
                        ({{ adjustment.code }})
                    </span>
                </span>

                <span>
                    {{
                        money(
                            adjustment.amount,
                        )
                    }}
                </span>
            </div>
        </details>
    </section>
</template>
