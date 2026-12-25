<script setup lang="ts">
import { t } from '@admin/i18n';
import Combobox from '@admin/Components/Combobox.vue';
import Dialog from '@admin/Components/Dialog.vue';
import FormField from '@admin/Components/FormField.vue';
import Icon from '@admin/Components/Icon.vue';
import { useAdminForm } from '@admin/forms';
import { getJson, HttpError, postJson } from '@admin/http';
import { useMoney } from '@admin/money';
import { inputClass, primaryButton, secondaryButton } from '@admin/styles';
import type { Option } from '@admin/types';
import { computed, onUnmounted, ref } from 'vue';
import AmountChangeSummary from './AmountChangeSummary.vue';
import type { OrderLine, OrderView } from './types';

type AddedLine = { variant_id: number; sku: string; name: string; quantity: number };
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
const preview = ref<Preview | null>(null);
const previewError = ref('');
const calculating = ref(false);

function emptyForm() {
    return { lines: [] as AddedLine[], reason: '', expected_total: props.order.amounts.total, customer_agreed: false, lock_version: props.order.lockVersion };
}

const { form, save } = useAdminForm(emptyForm(), { leaveGuard: false, lockVersion: () => props.order.lockVersion });

let timer: ReturnType<typeof setTimeout> | undefined;
let request = 0;

function cancelPreview(): void {
    clearTimeout(timer);
    request++;
}

onUnmounted(cancelPreview);

const validQuantities = computed(() => form.lines.every((line) => Number.isInteger(line.quantity) && line.quantity >= 1 && line.quantity <= 1000));

/** Tính lại sau khi ngừng sửa; tổng cũ bỏ ngay để không lưu theo số đã lỗi thời. */
function recalculate(delay = 300): void {
    cancelPreview();
    preview.value = null;
    previewError.value = '';
    form.customer_agreed = false;
    calculating.value = form.lines.length > 0 && validQuantities.value;
    if (!calculating.value) return;

    const current = request;
    timer = setTimeout(async () => {
        try {
            const result = await postJson<Preview>(`${props.url}/lines/preview`, { lines: form.lines.map(({ variant_id, quantity }) => ({ variant_id, quantity })) });
            if (current !== request) return;
            preview.value = result;
            form.expected_total = result.total;
        } catch (error) {
            if (current === request) previewError.value = error instanceof HttpError ? error.message : t('ordering::admin.orders_show.add_lines_failed');
        } finally {
            if (current === request) calculating.value = false;
        }
    }, delay);
}

async function searchVariants(term: string): Promise<Option[]> {
    if (term.trim().length < 2) return [];
    const { data } = await getJson<{ data: Array<Omit<AddedLine, 'quantity'>> }>(`${props.url}/lines/variants`, { q: term.trim() });

    return data.map((item) => ({ value: `${item.variant_id}|${item.sku}|${item.name}`, label: `${item.sku} — ${item.name}` }));
}

function addVariant(option: Option): void {
    const [id, code, ...name] = String(option.value).split('|');
    const existing = form.lines.find((line) => line.variant_id === Number(id));
    if (existing) existing.quantity++;
    else form.lines.push({ variant_id: Number(id), sku: code, name: name.join('|'), quantity: 1 });
    sku.value = '';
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
            <Combobox v-model="sku" :search="searchVariants" :placeholder="t('ordering::admin.orders_show.add_lines_search')"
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
