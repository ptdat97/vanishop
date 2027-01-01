<script setup lang="ts">
import { useMoney } from '@admin/money';

/** Số tiền (minor unit) theo định dạng của cửa hàng; `currency` khi dòng dữ liệu có tiền tệ riêng (đơn USD). Không ghi cứng ngôn ngữ hay ký hiệu tiền tệ. */
const props = defineProps<{ amount: number; currency?: string | null }>();

const money = useMoney(() => props.currency);
</script>

<template>
    <span class="whitespace-nowrap tabular-nums">{{ money(amount) }}</span>
</template>
