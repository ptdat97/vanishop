<script setup lang="ts">
import MoneyInput from '@admin/Components/MoneyInput.vue';
import PriceInput from '@admin/Components/PriceInput.vue';
import { t } from '@admin/i18n';
import AdminButton from '@admin/Components/AdminButton.vue';
import Icon from '@admin/Components/Icon.vue';
import FormField from '@admin/Components/FormField.vue';
import MediaPicker from '@admin/Components/Media/MediaPicker.vue';
import Select from '@admin/Components/Select.vue';
import { useLeaveGuard } from '@admin/forms';
import { labelOptions } from '@admin/options';
import { inputClass } from '@admin/styles';
import type { MediaItem } from '@admin/types';
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, useId, watch } from 'vue';
import VariantWeightInput from './VariantWeightInput.vue';

/**
 * Sản phẩm đơn: một SKU không màu, size… (ma trận 0 trục, một ô `values: []` — VariantMatrix). Ảnh, SKU, barcode, khối lượng,
 * trạng thái và trường do module góp (giá niêm yết, giá so sánh…). Gửi kèm form sản phẩm (một nút Lưu) qua
 * `payload()`; null = không đổi. Ảnh riêng của SKU được lưu ngay khi thao tác sau khi SKU đã được tạo.
 */
type FieldValue = string | number | boolean | null;
interface Field { key: string; label: string; type: string; required: boolean; options: Record<string, string>; help: string | null; selling_price: boolean }
interface Column { code: string; label: string; editable: boolean; fields: Field[] }
interface Variant { id: number; sku: string; barcode: string | null; status: string; weight_gram: number | null; images: Array<{ id: number; url: string }> }
interface Draft { sku: string; barcode: string | null; weight_gram: number | null; status: string; fields: Record<string, Record<string, FieldValue>> }

const props = defineProps<{
    /** '' khi sản phẩm chưa lưu. */
    productUrl: string;
    productCode: string;
    /** SKU đã lưu của sản phẩm đơn (null khi thêm mới hoặc chưa có SKU). */
    variant: Variant | null;
    /** Giá trị cột góp vào của SKU đã lưu. */
    values: Record<string, Record<string, FieldValue>>;
    columns: Column[];
    statusLabels: Record<string, string>;
    defaultWeightGram: number;
}>();

const page = usePage<{ errors: Record<string, string> }>();
const fieldId = useId();
const draft = reactive<Draft>({ sku: '', barcode: null, weight_gram: null, status: 'active', fields: {} });
/** SKU theo mã sản phẩm đến khi sửa tay (thêm mới). */
const skuEdited = ref(false);
let initial = '';

function init(): void {
    Object.assign(draft, {
        sku: props.variant?.sku ?? '', barcode: props.variant?.barcode ?? null, weight_gram: props.variant?.weight_gram ?? null,
        status: props.variant?.status ?? 'active', fields: JSON.parse(JSON.stringify(props.values ?? {})),
    });
    skuEdited.value = props.variant !== null;
    initial = JSON.stringify(draft);
}
init();
watch(() => JSON.stringify([props.variant && [props.variant.id, props.variant.sku, props.variant.barcode, props.variant.status, props.variant.weight_gram], props.values]), init);

const sku = computed({
    get: () => (skuEdited.value ? draft.sku : props.productCode.toUpperCase()),
    set: (value: string) => {
        skuEdited.value = true;
        draft.sku = value;
    },
});

const extensionFields = computed(() => props.columns.flatMap((column) => column.fields.map((field) => ({
    id: `${fieldId}-${column.code}.${field.key}`,
    label: column.editable ? field.label : t('catalog::admin.default_variant_editor.label_view_only', { label: field.label }),
    column,
    field,
}))));

const fieldValue = (column: Column, field: Field): FieldValue => draft.fields[column.code]?.[field.key] ?? null;
function setField(column: Column, field: Field, value: FieldValue): void {
    draft.fields[column.code] = { ...(draft.fields[column.code] ?? {}), [field.key]: value === '' ? null : value };
}

/** Thêm mới: chưa nhập gì thì lưu sản phẩm chưa có SKU. Đã có SKU: gửi khi có thay đổi. */
const dirty = computed(() => (props.variant ? JSON.stringify(draft) !== initial : skuEdited.value || JSON.stringify(draft) !== initial));

/** `force`: gửi cả khi không đổi (chuyển về sản phẩm đơn — server cần ô của SKU giữ lại). */
function payload(force = false): { axes: never[]; cells: Array<Record<string, unknown>> } | null {
    if (!dirty.value && !force) return null;
    return {
        axes: [],
        cells: [{
            values: [], enabled: true, status: draft.status, sku: sku.value, barcode: draft.barcode || null, weight_gram: draft.weight_gram,
            fields: Object.fromEntries(props.columns.filter((column) => column.editable).map((column) => [column.code, draft.fields[column.code] ?? {}])),
        }],
    };
}
defineExpose({ payload, dirty });
useLeaveGuard(() => dirty.value);

const rowError = computed(() => Object.entries(page.props.errors ?? {})
    .filter(([field]) => field === 'axes' || field === 'cells' || field === 'collapse_to' || field.startsWith('cells.0.') || (props.variant !== null && field === `variant.${props.variant.id}`))
    .map(([, message]) => message).join(' ') || null);

// Ảnh của SKU đã lưu: chọn từ thư viện / xoá, lưu ngay.
const picking = ref(false);
const imagesUrl = computed(() => (props.variant ? `${props.productUrl}/variants/${props.variant.id}/images` : ''));
function attach(items: MediaItem[]): void {
    picking.value = false;
    if (imagesUrl.value && items.length) {
        router.post(`${imagesUrl.value}/library`, { media_ids: items.map((item) => item.id) }, { preserveScroll: true });
    }
}
function removeImage(imageId: number): void {
    router.delete(`${imagesUrl.value}/${imageId}`, { preserveScroll: true });
}
</script>

<template>
    <div class="@container min-w-0 space-y-4" data-single-variant>
        <div class="grid gap-4 @sm:grid-cols-2 @3xl:grid-cols-3">
            <FormField :for="`${fieldId}-sku`" label="SKU">
                <input :id="`${fieldId}-sku`" v-model="sku" :class="inputClass" class="font-mono" aria-label="SKU" />
            </FormField>
            <FormField :for="`${fieldId}-barcode`" label="Barcode">
                <input :id="`${fieldId}-barcode`" v-model="draft.barcode" :class="inputClass" class="font-mono" aria-label="Barcode" />
            </FormField>
            <FormField :for="`${fieldId}-weight`" :label="t('catalog::admin.default_variant_editor.weight')">
                <VariantWeightInput :id="`${fieldId}-weight`" v-model="draft.weight_gram" :default-grams="defaultWeightGram" />
            </FormField>
            <FormField :for="`${fieldId}-status`" :label="t('catalog::admin.default_variant_editor.status')">
                <Select :id="`${fieldId}-status`" v-model="draft.status" :options="labelOptions(statusLabels)" />
            </FormField>
            <FormField v-for="{ id, label, column, field } in extensionFields" :key="id" :for="id" :label="label" :hint="field.help ?? undefined" class="min-w-0">
                <input
                    v-if="field.type === 'bool'"
                    :id="id"
                    type="checkbox"
                    :checked="Boolean(fieldValue(column, field))"
                    :disabled="!column.editable"
                    :aria-label="field.label"
                    @change="setField(column, field, ($event.target as HTMLInputElement).checked)"
                />
                <Select v-else-if="field.type === 'select'" :id="id" :model-value="fieldValue(column, field) as string | null" :options="labelOptions(field.options)" :disabled="!column.editable" :aria-label="field.label" @change="setField(column, field, $event)" />
                <component :is="field.selling_price ? PriceInput : MoneyInput" v-else-if="field.type === 'money'" :id="id" :model-value="fieldValue(column, field) as number | null" :disabled="!column.editable" :aria-label="field.label" @update:model-value="setField(column, field, $event ?? '')" />
                <input
                    v-else
                    :id="id"
                    :value="fieldValue(column, field) ?? ''"
                    :type="field.type === 'int' ? 'number' : 'text'"
                    :class="[inputClass, field.type === 'int' && 'tabular-nums']"
                    :disabled="!column.editable"
                    :aria-label="field.label"
                    @input="setField(column, field, field.type === 'int' && ($event.target as HTMLInputElement).value !== '' ? Number(($event.target as HTMLInputElement).value) : ($event.target as HTMLInputElement).value)"
                />
            </FormField>
        </div>
        <p v-if="rowError" class="text-sm text-red-600" role="alert">{{ rowError }}</p>
        <div v-if="variant" class="space-y-2 border-t border-slate-200 pt-4" role="group" :aria-labelledby="`${fieldId}-images`">
            <h3 :id="`${fieldId}-images`" class="text-[13px] font-medium text-slate-700">{{ t('catalog::admin.default_variant_editor.image') }}</h3>
            <div class="flex flex-wrap items-start gap-2">
                <div v-for="image in variant.images" :key="image.id" class="relative">
                    <img :src="image.url" alt="" class="h-24 w-18 rounded border border-slate-200 object-cover" />
                    <AdminButton variant="plain" class="absolute top-1 right-1 grid size-6 place-items-center rounded-full bg-white text-xs text-red-700 shadow" :aria-label="t('catalog::admin.default_variant_editor.delete_image')" @click="removeImage(image.id)"><Icon name="x" class="size-3.5" /></AdminButton>
                </div>
                <AdminButton @click="picking = true">{{ t('catalog::admin.default_variant_editor.image_2') }}</AdminButton>
            </div>
        </div>
        <MediaPicker v-if="variant" :open="picking" :title="t('catalog::admin.default_variant_editor.image_sku')" @update:open="(value) => !value && (picking = false)" @select="attach" />
    </div>
</template>
