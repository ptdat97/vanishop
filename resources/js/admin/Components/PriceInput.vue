<script setup lang="ts">
import MoneyInput from '@admin/Components/MoneyInput.vue';
import { t } from '@admin/i18n';
import { formatMoney, useMoneyRules } from '@admin/money';
import { addTax, removeTax } from '@admin/moneyInput';
import type { SharedProps } from '@admin/types';
import { usePage } from '@inertiajs/vue3';
import { computed, useAttrs } from 'vue';

/**
 * Ô nhập giá bán: `v-model` luôn là giá khách trả (đã gồm thuế). Cửa hàng chọn nhập giá chưa thuế (`app.priceEntryTaxBp` > 0)
 * thì ô hiện và nhận giá chưa thuế, dòng dưới cho biết giá khách trả. Trang ở tiền tệ khác tiền tệ cửa hàng không quy đổi.
 * Chỉ dùng cho giá bán; giá vốn, phí, mức giảm dùng `MoneyInput`.
 */
defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<{ modelValue: number | null | undefined; min?: number; max?: number }>(), { min: 0, max: undefined });
const emit = defineEmits<{ 'update:modelValue': [value: number | null] }>();
const attrs = useAttrs();
const inputAttrs = computed(() => Object.fromEntries(Object.entries(attrs).filter(([key]) => key !== 'class' && key !== 'style')));

const page = usePage<SharedProps>();
const rules = useMoneyRules();
const rateBp = computed(() => (rules.value.currency === page.props.app.money.currency ? (page.props.app.priceEntryTaxBp ?? 0) : 0));
const shown = computed(() => (typeof props.modelValue === 'number' && rateBp.value > 0 ? removeTax(props.modelValue, rateBp.value) : props.modelValue));
const shownMax = computed(() => (props.max !== undefined && rateBp.value > 0 ? Math.floor((props.max * 10000) / (10000 + rateBp.value)) : props.max));
const hint = computed(() => {
    if (rateBp.value === 0) {
        return undefined;
    }

    return typeof props.modelValue === 'number'
        ? t('shared::admin.price_input.customer_pays', { amount: formatMoney(props.modelValue, rules.value) })
        : t('shared::admin.price_input.before_tax');
});

function update(value: number | null): void {
    emit('update:modelValue', value === null || rateBp.value === 0 ? value : addTax(value, rateBp.value));
}
</script>

<template>
    <div :class="attrs.class" :style="attrs.style as string | undefined" data-price-input>
        <MoneyInput v-bind="inputAttrs" :model-value="shown" :min="min" :max="shownMax" :aria-description="hint" @update:model-value="update" />
        <p v-if="hint" class="mt-1 text-xs text-slate-500" aria-hidden="true" data-price-entry-hint>{{ hint }}</p>
    </div>
</template>
