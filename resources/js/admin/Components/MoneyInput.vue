<script setup lang="ts">
import { caretAfterFormat, formatMoneyInput, parseMoneyInput } from '@admin/moneyInput';
import { useMoneyRules } from '@admin/money';
import { inputClass } from '@admin/styles';
import { computed, ref, useAttrs, watch } from 'vue';

/**
 * Ô nhập tiền của Admin: `v-model` là số nguyên minor unit (VND: đồng) hoặc `null` khi rỗng; hiển thị nhóm nghìn khi gõ
 * (1.500.000) và ký hiệu tiền của cửa hàng (hoặc của trang, `provideMoney`; hoặc của prop `currency`). Chỉ nhận chữ số (dán số kèm ký hiệu tiền vẫn đọc đúng). `class` (độ rộng) gắn vào khung; thuộc tính khác (`aria-label`,
 * `disabled`, `id`, `data-*`) gắn vào ô input; `min`/`max` chặn khi rời ô (server vẫn kiểm).
 */
defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<{ modelValue: number | null | undefined; min?: number; max?: number; placeholder?: string; currency?: string | null }>(), {
    min: 0,
    max: undefined,
    placeholder: undefined,
    currency: undefined,
});
const emit = defineEmits<{ 'update:modelValue': [value: number | null] }>();
const attrs = useAttrs();
/** `class`/`style` (độ rộng…) cho khung ngoài để ký hiệu tiền bám đúng mép ô; thuộc tính còn lại cho ô input. */
const inputAttrs = computed(() => Object.fromEntries(Object.entries(attrs).filter(([key]) => key !== 'class' && key !== 'style')));

const rules = useMoneyRules(() => props.currency);
const text = ref(formatMoneyInput(props.modelValue ?? null, rules.value));

watch(
    () => props.modelValue,
    (value) => {
        if (parseMoneyInput(text.value, rules.value) !== (value ?? null)) {
            text.value = formatMoneyInput(value ?? null, rules.value);
        }
    },
);

function onInput(event: Event): void {
    const input = event.target as HTMLInputElement;
    const caret = input.selectionStart ?? input.value.length;
    const digitsBefore = input.value.slice(0, caret).replace(/\D/g, '').length;
    const amount = parseMoneyInput(input.value, rules.value);
    // exponent > 0: đang gõ dở phần lẻ (vd. "12,") thì giữ nguyên chữ, chỉ định dạng lại khi rời ô.
    const typingFraction = rules.value.exponent > 0 && input.value.includes(rules.value.decimalSeparator);
    text.value = typingFraction ? input.value : formatMoneyInput(amount, rules.value);
    input.value = text.value;
    if (!typingFraction && document.activeElement === input) {
        const position = caretAfterFormat(text.value, digitsBefore);
        input.setSelectionRange(position, position);
    }
    emit('update:modelValue', amount);
}

function onBlur(): void {
    let amount = parseMoneyInput(text.value, rules.value);
    if (amount !== null && amount < props.min) {
        amount = props.min;
    }
    if (amount !== null && props.max !== undefined && amount > props.max) {
        amount = props.max;
    }
    text.value = formatMoneyInput(amount, rules.value);
    if (amount !== (props.modelValue ?? null)) {
        emit('update:modelValue', amount);
    }
}
</script>

<template>
    <div class="relative" :class="attrs.class" :style="attrs.style as string | undefined" data-money-input>
        <input
            v-bind="inputAttrs"
            :value="text"
            type="text"
            :inputmode="rules.exponent > 0 ? 'decimal' : 'numeric'"
            autocomplete="off"
            :placeholder="placeholder"
            :class="inputClass"
            class="pr-9 text-right tabular-nums"
            @input="onInput"
            @blur="onBlur"
        />
        <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-slate-500" aria-hidden="true">{{ rules.symbol }}</span>
    </div>
</template>
