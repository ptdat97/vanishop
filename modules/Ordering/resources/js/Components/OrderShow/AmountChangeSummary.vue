<script setup lang="ts">
import { t } from '@admin/i18n';
import { useMoney } from '@admin/money';
import { computed } from 'vue';

/** Tổng cũ, tổng mới và số tiền khách trả thêm hoặc được bớt trước khi lưu một lần sửa đơn (L117). */
const props = defineProps<{
    total: number;
    newTotal: number;
    /** Đơn trả khi nhận hàng, chưa thu: chênh lệch đi thẳng vào tiền thu hộ. */
    cashOnDelivery: boolean;
}>();

/** Khách đã đồng ý trả thêm; chỉ hỏi khi tổng tăng. */
const agreed = defineModel<boolean>('agreed', { required: true });

const money = useMoney();
const difference = computed(() => props.newTotal - props.total);

const differenceLabel = computed(() => {
    if (props.cashOnDelivery) {
        return t(difference.value > 0 ? 'ordering::admin.orders_show.amount_change_cod_more' : 'ordering::admin.orders_show.amount_change_cod_less');
    }

    return t(difference.value > 0 ? 'ordering::admin.orders_show.amount_change_collect' : 'ordering::admin.orders_show.amount_change_return');
});
</script>

<template>
    <div class="space-y-3">
        <dl class="space-y-1 rounded-md bg-slate-50 p-3 text-sm tabular-nums" aria-live="polite" data-amount-change>
            <div class="flex justify-between gap-3 text-slate-600">
                <dt>{{ t('ordering::admin.orders_show.amount_change_old_total') }}</dt>
                <dd>{{ money(total) }}</dd>
            </div>
            <div class="flex justify-between gap-3 font-semibold">
                <dt>{{ t('ordering::admin.orders_show.amount_change_new_total') }}</dt>
                <dd data-new-total>{{ money(newTotal) }}</dd>
            </div>
            <div v-if="difference !== 0" class="flex justify-between gap-3" :class="difference > 0 ? 'text-amber-700' : 'text-emerald-700'">
                <dt>{{ differenceLabel }}</dt>
                <dd data-difference>{{ money(Math.abs(difference)) }}</dd>
            </div>
        </dl>

        <p v-if="difference < 0 && !cashOnDelivery" class="text-xs text-slate-500">{{ t('ordering::admin.orders_show.amount_change_return_hint') }}</p>

        <label v-if="difference > 0" class="flex items-center gap-2 text-sm">
            <input v-model="agreed" type="checkbox" data-customer-agreed /> {{ t('ordering::admin.orders_show.amount_change_customer_agreed') }}
        </label>
    </div>
</template>
