<script setup lang="ts">
import { t } from '@admin/i18n';
import Combobox from '@admin/Components/Combobox.vue';
import Dialog from '@admin/Components/Dialog.vue';
import FormField from '@admin/Components/FormField.vue';
import Icon from '@admin/Components/Icon.vue';
import { useAdminForm } from '@admin/forms';
import { useMoney } from '@admin/money';
import { inputClass, primaryButton, secondaryButton } from '@admin/styles';
import type { Option } from '@admin/types';
import { computed, nextTick, ref } from 'vue';
import AmountChangeSummary from './AmountChangeSummary.vue';
import { matchOf, searchVariants, useLinePreview, type VariantMatch } from './linePreview';
import type { OrderLine, OrderView } from './types';

type AddedLine = VariantMatch & { quantity: number };
type Preview = {
    lines: Array<{ variant_id: number; quantity: number; unit_amount: number; compare_at_amount: number | null; total_amount: number; available: number | null }>;
    unavailable: number[];
    issues: string[];
    total: number;
};

/** Hộp thêm hàng hoặc tăng số lượng trước khi hàng rời kho (L117): giá, tồn và tổng mới do server tính lại sau mỗi lần sửa. */
const props = defineProps<{
    /** URL của đơn (`…/orders/{id}`). */
    url: string;
    order: OrderView;
}>();

const money = useMoney();
const dialogOpen = ref(false);
const sku = ref('');

function emptyForm() {
    return { lines: [] as AddedLine[], reason: '', expected_total: props.order.amounts.total, customer_agreed: false, lock_version: props.order.lockVersion };
}

const { form, save } = useAdminForm(emptyForm(), { leaveGuard: false, lockVersion: () => props.order.lockVersion });

const validQuantities = computed(() => form.lines.every((line) => Number.isInteger(line.quantity) && line.quantity >= 1 && line.quantity <= 1000));

const { preview, error: previewError, calculating, recalculate: requestPreview } = useLinePreview<Preview>(
    () => (form.lines.length > 0 && validQuantities.value ? { url: `${props.url}/lines/preview`, data: { lines: form.lines.map(({ variant_id, quantity }) => ({ variant_id, quantity })) } } : null),
    (result) => {
        form.expected_total = result.total;
    },
);

function recalculate(delay?: number): void {
    form.customer_agreed = false;
    requestPreview(delay);
}

function addVariant(option: Option): void {
    const match = matchOf(option);
    const existing = form.lines.find((line) => line.variant_id === match.variant_id);
    if (existing) existing.quantity++;
    else form.lines.push({ ...match, quantity: 1 });
    // Chờ ô nhận xong lựa chọn rồi mới xoá, nếu không ô vẫn giữ tên món vừa chọn.
    void nextTick(() => (sku.value = ''));
    recalculate(0);
}

function removeLine(line: AddedLine): void {
    form.lines.splice(form.lines.indexOf(line), 1);
    recalculate(0);
}

const rows = computed(() =>
    form.lines.map((line) => {
        const priced = preview.value?.lines.find((item) => item.variant_id === line.variant_id);
        const available = priced?.available ?? null;

        return { line, priced, notSold: preview.value?.unavailable.includes(line.variant_id) ?? false, short: priced !== undefined && available !== null && available < line.quantity, available };
    }),
);

const canSubmit = computed(
    () =>
        !form.processing &&
        !calculating.value &&
        preview.value !== null &&
        !preview.value.issues.length &&
        !rows.value.some((row) => row.notSold || row.short) &&
        !!form.reason.trim() &&
        (preview.value.total <= props.order.amounts.total || form.customer_agreed),
);

function open(line?: OrderLine): void {
    form.defaults(emptyForm());
    form.reset();
    form.clearErrors();
    sku.value = '';
    if (line) form.lines.push({ variant_id: line.variant_id, sku: line.sku, name: [line.name, line.variant_label].filter(Boolean).join(' '), quantity: 1 });
    dialogOpen.value = true;
    recalculate(0);
}

function submit(): void {
    if (!canSubmit.value) return;

    save('post', `${props.url}/lines`, {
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
    <Dialog v-model:open="dialogOpen" :title="t('ordering::admin.orders_show.add_lines')" :dirty="form.isDirty">
        <form id="add-lines-form" class="space-y-4" data-add-lines-form @submit.prevent="submit">
            <Combobox v-model="sku" :search="(term) => searchVariants(url, term)" :placeholder="t('ordering::admin.orders_show.add_lines_search')"
                :aria-label="t('ordering::admin.orders_show.add_lines_search_label')" :empty-text="t('ordering::admin.orders_show.add_lines_none_found')"
                data-add-lines-search @select="addVariant" />

            <ul v-if="rows.length" class="divide-y divide-slate-100 rounded-md border border-slate-200 text-sm" role="list">
                <li v-for="{ line, priced, notSold, short, available } in rows" :key="line.variant_id" class="flex flex-wrap items-center gap-x-3 gap-y-2 p-3" :data-added-line="line.sku">
                    <div class="min-w-40 flex-1">
                        {{ line.name }}
                        <div class="font-mono text-xs text-slate-400">{{ line.sku }}</div>
                        <div v-if="notSold" class="text-xs text-red-600">{{ t('ordering::admin.orders_show.add_lines_not_sold') }}</div>
                        <div v-else-if="short" class="text-xs text-red-600">{{ t('ordering::admin.orders_show.add_lines_short', { count: available ?? 0 }) }}</div>
                        <div v-else-if="available !== null" class="text-xs text-slate-500">{{ t('ordering::admin.orders_show.add_lines_available', { count: available }) }}</div>
                    </div>
                    <div class="text-right tabular-nums">
                        <span class="sr-only">{{ t('ordering::admin.orders_show.add_lines_unit_price') }}</span>
                        <template v-if="priced">{{ money(priced.unit_amount) }}</template>
                        <template v-else>—</template>
                        <div v-if="priced?.compare_at_amount" class="text-xs text-slate-400 line-through">{{ money(priced.compare_at_amount) }}</div>
                    </div>
                    <input v-model.number="line.quantity" type="number" min="1" max="1000" step="1" required :class="[inputClass, 'w-20 text-right tabular-nums']"
                        :aria-label="t('ordering::admin.orders_show.add_lines_quantity', { sku: line.sku })" @input="recalculate()" />
                    <button type="button" class="flex size-9 items-center justify-center rounded-md text-slate-500 hover:bg-slate-100 hover:text-red-600"
                        :aria-label="t('ordering::admin.orders_show.add_lines_remove', { sku: line.sku })" @click="removeLine(line)">
                        <Icon name="x" class="size-4" />
                    </button>
                </li>
            </ul>

            <p v-if="calculating" class="text-sm text-slate-500" aria-live="polite">{{ t('ordering::admin.orders_show.add_lines_calculating') }}</p>
            <div v-if="previewError" class="flex flex-wrap items-center gap-3 text-sm text-red-600" role="alert">
                {{ previewError }}
                <button type="button" :class="secondaryButton" @click="recalculate(0)">{{ t('ordering::admin.orders_show.add_lines_retry') }}</button>
            </div>
            <p v-for="issue in preview?.issues ?? []" :key="issue" class="text-sm text-red-600" role="alert">{{ issue }}</p>

            <FormField :label="t('ordering::admin.orders_show.reason')" :error="form.errors.reason" required>
                <input v-model="form.reason" :class="inputClass" maxlength="255" required :placeholder="t('ordering::admin.orders_show.add_lines_reason_placeholder')" data-add-lines-reason />
            </FormField>

            <AmountChangeSummary v-if="preview" v-model:agreed="form.customer_agreed" :total="order.amounts.total" :new-total="preview.total"
                :cash-on-delivery="order.paymentStatus === 'cod_pending'" />

            <p class="text-xs text-slate-500">{{ t('ordering::admin.orders_show.add_lines_help') }}</p>
        </form>

        <template #footer>
            <button type="submit" form="add-lines-form" :class="primaryButton" :disabled="!canSubmit" data-add-lines-submit>
                {{ t('ordering::admin.orders_show.add_lines_submit') }}
            </button>
        </template>
    </Dialog>
</template>
