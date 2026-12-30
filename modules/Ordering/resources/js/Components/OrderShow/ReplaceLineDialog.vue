<script setup lang="ts">
import { t } from '@admin/i18n';
import Combobox from '@admin/Components/Combobox.vue';
import Dialog from '@admin/Components/Dialog.vue';
import FormField from '@admin/Components/FormField.vue';
import { useAdminForm } from '@admin/forms';
import { useMoney } from '@admin/money';
import { inputClass, primaryButton, secondaryButton } from '@admin/styles';
import type { Option } from '@admin/types';
import { computed, nextTick, ref } from 'vue';
import AmountChangeSummary from './AmountChangeSummary.vue';
import { matchOf, searchVariants, useLinePreview, type VariantMatch } from './linePreview';
import type { OrderLine, OrderView } from './types';

type Preview = {
    line: { variant_id: number; unit_amount: number; compare_at_amount: number | null; total_amount: number; available: number | null };
    removed: number;
    clawback: number;
    issues: string[];
    total: number;
};

/** Hộp đổi một dòng sang mẫu khác trước khi hàng rời kho (L117): giá mẫu mới, ưu đãi mất đi và tổng mới do server tính. */
const props = defineProps<{
    /** URL của đơn (`…/orders/{id}`). */
    url: string;
    order: OrderView;
}>();

const money = useMoney();
const dialogOpen = ref(false);
const line = ref<OrderLine | null>(null);
const target = ref<VariantMatch | null>(null);
const sku = ref('');

function emptyForm() {
    return { variant_id: 0, quantity: line.value?.quantity ?? 1, reason: '', expected_total: props.order.amounts.total, customer_agreed: false, lock_version: props.order.lockVersion };
}

const { form, save } = useAdminForm(emptyForm(), { leaveGuard: false, lockVersion: () => props.order.lockVersion });

const lineUrl = computed(() => `${props.url}/lines/${line.value?.id}/replace`);
const validQuantity = computed(() => Number.isInteger(form.quantity) && form.quantity >= 1 && form.quantity <= (line.value?.quantity ?? 0));

const { preview, error, calculating, recalculate: requestPreview } = useLinePreview<Preview>(
    () => (form.variant_id > 0 && validQuantity.value ? { url: `${lineUrl.value}/preview`, data: { variant_id: form.variant_id, quantity: form.quantity } } : null),
    (result) => {
        form.expected_total = result.total;
    },
);

function recalculate(delay?: number): void {
    form.customer_agreed = false;
    requestPreview(delay);
}

function choose(option: Option): void {
    target.value = matchOf(option);
    form.variant_id = target.value.variant_id;
    // Chờ ô nhận xong lựa chọn rồi mới xoá, nếu không ô vẫn giữ tên món vừa chọn.
    void nextTick(() => (sku.value = ''));
    recalculate(0);
}

const short = computed(() => preview.value !== null && preview.value.line.available !== null && preview.value.line.available < form.quantity);

const canSubmit = computed(
    () =>
        !form.processing &&
        !calculating.value &&
        preview.value !== null &&
        !preview.value.issues.length &&
        !short.value &&
        !!form.reason.trim() &&
        (preview.value.total <= props.order.amounts.total || form.customer_agreed),
);

function open(selected: OrderLine): void {
    line.value = selected;
    target.value = null;
    sku.value = '';
    form.defaults(emptyForm());
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
    recalculate(0);
}

function submit(): void {
    if (!canSubmit.value) return;

    save('post', lineUrl.value, {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
        },
        // Giá hoặc tồn vừa đổi: tính lại để nhân viên thấy số mới.
        onError: () => recalculate(0),
    });
}

defineExpose({ open });
</script>

<template>
    <Dialog v-model:open="dialogOpen" :title="t('ordering::admin.orders_show.replace_line')"
        :subtitle="line ? [line.name, line.variant_label || line.sku].join(' · ') : undefined" :dirty="form.isDirty">
        <form id="replace-line-form" class="space-y-4" data-replace-line-form @submit.prevent="submit">
            <Combobox v-model="sku" :search="(term) => searchVariants(url, term)" :placeholder="t('ordering::admin.orders_show.add_lines_search')"
                :aria-label="t('ordering::admin.orders_show.replace_line_to')" :empty-text="t('ordering::admin.orders_show.add_lines_none_found')" @select="choose" />

            <div v-if="target" class="flex flex-wrap justify-between gap-x-3 gap-y-1 rounded-md border border-slate-200 p-3 text-sm" data-replace-target>
                <div>
                    {{ target.name }}
                    <div class="font-mono text-xs text-slate-400">{{ target.sku }}</div>
                    <div v-if="preview && preview.line.available !== null" class="text-xs" :class="short ? 'text-red-600' : 'text-slate-500'">
                        {{ t(short ? 'ordering::admin.orders_show.add_lines_short' : 'ordering::admin.orders_show.add_lines_available', { count: preview.line.available }) }}
                    </div>
                </div>
                <div v-if="preview" class="text-right tabular-nums">
                    <span class="sr-only">{{ t('ordering::admin.orders_show.add_lines_unit_price') }}</span>
                    {{ money(preview.line.unit_amount) }}
                    <div v-if="preview.line.compare_at_amount" class="text-xs text-slate-400 line-through">{{ money(preview.line.compare_at_amount) }}</div>
                </div>
            </div>

            <FormField :label="t('ordering::admin.orders_show.change_variant_quantity')" :error="form.errors.quantity" required
                :hint="t('ordering::admin.orders_show.change_variant_quantity_hint', { count: line?.quantity ?? 0 })">
                <input v-model.number="form.quantity" type="number" min="1" step="1" :max="line?.quantity ?? 1" :class="[inputClass, 'w-24']" required
                    data-replace-quantity @input="recalculate()" />
            </FormField>

            <p v-if="calculating" class="text-sm text-slate-500" aria-live="polite">{{ t('ordering::admin.orders_show.add_lines_calculating') }}</p>
            <div v-if="error" class="flex flex-wrap items-center gap-3 text-sm text-red-600" role="alert">
                {{ error }}
                <button type="button" :class="secondaryButton" @click="recalculate(0)">{{ t('ordering::admin.orders_show.add_lines_retry') }}</button>
            </div>
            <p v-for="issue in preview?.issues ?? []" :key="issue" class="text-sm text-red-600" role="alert">{{ issue }}</p>

            <FormField :label="t('ordering::admin.orders_show.reason')" :error="form.errors.reason" required>
                <input v-model="form.reason" :class="inputClass" maxlength="255" required :placeholder="t('ordering::admin.orders_show.replace_line_reason_placeholder')" data-replace-reason />
            </FormField>

            <template v-if="preview">
                <dl class="space-y-1 px-3 text-sm tabular-nums text-slate-600" data-replace-breakdown>
                    <div class="flex justify-between gap-3">
                        <dt>{{ t('ordering::admin.orders_show.replace_line_removed') }}</dt>
                        <dd>{{ money(-preview.removed) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt>{{ t('ordering::admin.orders_show.replace_line_added') }}</dt>
                        <dd>{{ money(preview.line.total_amount) }}</dd>
                    </div>
                    <div v-if="preview.clawback" class="flex justify-between gap-3 text-amber-700" data-replace-clawback>
                        <dt>{{ t('ordering::admin.orders_show.replace_line_clawback') }}</dt>
                        <dd>{{ money(preview.clawback) }}</dd>
                    </div>
                </dl>
                <AmountChangeSummary v-model:agreed="form.customer_agreed" :total="order.amounts.total" :new-total="preview.total" :cash-on-delivery="order.paymentStatus === 'cod_pending'" />
            </template>

            <p class="text-xs text-slate-500">{{ t('ordering::admin.orders_show.replace_line_help') }}</p>
        </form>

        <template #footer>
            <button type="submit" form="replace-line-form" :class="primaryButton" :disabled="!canSubmit" data-replace-submit>
                {{ t('ordering::admin.orders_show.replace_line_submit') }}
            </button>
        </template>
    </Dialog>
</template>
