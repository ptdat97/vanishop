<script setup lang="ts">
import { t } from '@admin/i18n';
import Dialog from '@admin/Components/Dialog.vue';
import FormField from '@admin/Components/FormField.vue';
import MoneyInput from '@admin/Components/MoneyInput.vue';
import { useAdminForm } from '@admin/forms';
import { useMoney } from '@admin/money';
import { inputClass, primaryButton } from '@admin/styles';
import { computed, ref } from 'vue';
import AmountChangeSummary from './AmountChangeSummary.vue';
import type { OrderView } from './types';

/** Hộp sửa phí giao trước khi hàng rời kho (L117). */
const props = defineProps<{
    /** URL của đơn (`…/orders/{id}`). */
    url: string;
    order: OrderView;
}>();

const dialogOpen = ref(false);
const money = useMoney();

const { form, save } = useAdminForm({ amount: props.order.amounts.shipping as number | null, reason: '', customer_agreed: false, lock_version: props.order.lockVersion }, {
    leaveGuard: false,
    lockVersion: () => props.order.lockVersion,
});

const newTotal = computed(() => props.order.amounts.total - props.order.amounts.shipping + (form.amount ?? props.order.amounts.shipping));

const canSubmit = computed(
    () =>
        !form.processing &&
        form.amount !== null &&
        form.amount !== props.order.amounts.shipping &&
        !!form.reason.trim() &&
        (newTotal.value <= props.order.amounts.total || form.customer_agreed),
);

function open(): void {
    form.defaults({ amount: props.order.amounts.shipping, reason: '', customer_agreed: false, lock_version: props.order.lockVersion });
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
}

function submit(): void {
    if (!canSubmit.value) return;

    save('post', `${props.url}/shipping-fee`, {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
        },
    });
}

defineExpose({ open });
</script>

<template>
    <Dialog v-model:open="dialogOpen" :title="t('ordering::admin.orders_show.change_shipping_fee')" :subtitle="order.shippingMethod.label" :dirty="form.isDirty">
        <form id="change-shipping-fee-form" class="space-y-4" data-shipping-fee-form @submit.prevent="submit">
            <FormField :label="t('ordering::admin.orders_show.change_shipping_fee_amount')" :error="form.errors.amount" required
                :hint="t('ordering::admin.orders_show.change_shipping_fee_current', { amount: money(order.amounts.shipping) })">
                <MoneyInput v-model="form.amount" class="w-48" :currency="order.currencyCode" data-shipping-fee-amount />
            </FormField>

            <FormField :label="t('ordering::admin.orders_show.change_shipping_fee_reason')" :error="form.errors.reason" required>
                <input v-model="form.reason" :class="inputClass" maxlength="255" required
                    :placeholder="t('ordering::admin.orders_show.change_shipping_fee_reason_placeholder')" data-shipping-fee-reason />
            </FormField>

            <AmountChangeSummary v-model:agreed="form.customer_agreed" :total="order.amounts.total" :new-total="newTotal"
                :cash-on-delivery="order.paymentStatus === 'cod_pending'" />

            <p class="text-xs text-slate-500">{{ t('ordering::admin.orders_show.amount_change_help') }}</p>
        </form>

        <template #footer>
            <button type="submit" form="change-shipping-fee-form" :class="primaryButton" :disabled="!canSubmit" data-shipping-fee-submit>
                {{ t('ordering::admin.orders_show.change_shipping_fee_submit') }}
            </button>
        </template>
    </Dialog>
</template>
