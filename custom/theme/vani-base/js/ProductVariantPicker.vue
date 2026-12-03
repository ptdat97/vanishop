<script setup lang="ts">
/*
 * Bộ chọn biến thể tương tác của trang sản phẩm (ADR-045, 1–3 trục): mỗi trục một hàng. Dữ liệu `variant_state` do Core
 * dựng (Storefront\View\ProductPage); trạng thái ban đầu lấy từ bộ chọn HTML server đã render (khách có thể đã chọn trước
 * khi Vue tải). Gửi form như bộ chọn HTML: `axis[<mã trục>]` cho mọi trục và `variant_id` khi đủ trục và SKU mua được —
 * server kiểm SKU khớp mọi trục đã gửi (CartLineRequest).
 *
 * Giá trị không còn hàng với các trục đã chọn: gạch ngang, vẫn chọn được (hiện SKU hết hàng). Giá trị không có tổ hợp với
 * các trục đã chọn: nét đứt, chọn vào thì bỏ các trục không khớp. Trục chỉ còn một giá trị có tổ hợp thì tự chọn.
 */
import { computed, onMounted, ref } from 'vue';

type Availability = 'in_stock' | 'low_stock' | 'out_of_stock' | null;
type OptionValue = { id: number; code: string; name: string; hex: string | null; image_url: string | null };
type Option = { code: string; name: string; display_type: 'swatch' | 'button' | 'dropdown' | string; values: OptionValue[] };
type Variant = { id: number; sku: string; values: Record<string, number>; availability: Availability; purchasable: boolean; price_html: string | null; images: number[] };
type Selection = Record<string, number | null>;
type ValueStatus = 'available' | 'sold_out' | 'unavailable';
export type PickerChange = { variant: Variant | null; images: number[] | null; missing: string[] };

const props = defineProps<{
    state: {
        options: Option[];
        variants: Variant[];
        labels: Record<'sku' | 'in_stock' | 'low_stock' | 'out_of_stock' | 'out_of_stock_suffix' | 'unavailable_suffix', string>;
    };
    initial: Selection;
}>();
const emit = defineEmits<{ change: [PickerChange]; ready: [PickerChange] }>();

const options = props.state.options;
const variants = props.state.variants;

const matches = (variant: Variant, selection: Selection, except: string | null = null): boolean =>
    Object.entries(selection).every(([code, valueId]) => code === except || valueId === null || variant.values[code] === valueId);

/** Bỏ trục không còn tổ hợp với trục vừa chọn (giữ theo thứ tự trục), rồi tự chọn trục chỉ còn một giá trị. */
function settle(selection: Selection, keep: string | null): Selection {
    const kept: Selection = keep === null ? {} : { [keep]: selection[keep] ?? null };
    for (const option of options) {
        const valueId = selection[option.code] ?? null;
        if (option.code === keep || valueId === null) continue;
        if (variants.some((variant) => matches(variant, { ...kept, [option.code]: valueId }))) kept[option.code] = valueId;
    }
    for (const option of options) {
        if (kept[option.code] != null) continue;
        const reachable = option.values.filter((value) => variants.some((variant) => variant.values[option.code] === value.id && matches(variant, kept, option.code)));
        kept[option.code] = reachable.length === 1 ? reachable[0].id : null;
    }

    return kept;
}

const selection = ref<Selection>(settle(props.initial, null));

const variant = computed<Variant | null>(() =>
    options.every((option) => selection.value[option.code] != null) ? (variants.find((candidate) => matches(candidate, selection.value)) ?? null) : null,
);

function status(option: Option, value: OptionValue): ValueStatus {
    const candidates = variants.filter((candidate) => candidate.values[option.code] === value.id && matches(candidate, selection.value, option.code));
    if (candidates.length === 0) return 'unavailable';

    return candidates.some((candidate) => candidate.purchasable) ? 'available' : 'sold_out';
}

const selectedName = (option: Option): string => option.values.find((value) => value.id === selection.value[option.code])?.name ?? '';

/** Ảnh của SKU đã chọn; chưa đủ trục thì ảnh của mọi SKU khớp các trục đã chọn; không có ảnh riêng → null (cả gallery). */
function images(): number[] | null {
    const sources = variant.value ? [variant.value] : variants.filter((candidate) => matches(candidate, selection.value));
    const indexes = [...new Set(sources.flatMap((candidate) => candidate.images))].sort((a, b) => a - b);

    return indexes.length ? indexes : null;
}

const payload = (): PickerChange => ({
    variant: variant.value,
    images: images(),
    missing: options.filter((option) => selection.value[option.code] == null).map((option) => option.name),
});

function choose(option: Option, valueId: number): void {
    selection.value = settle({ ...selection.value, [option.code]: valueId }, option.code);
    emit('change', payload());
}

function onSelect(option: Option, event: Event): void {
    const code = (event.target as HTMLSelectElement).value;
    const value = option.values.find((candidate) => candidate.code === code);
    if (value) choose(option, value.id);
}

const availabilityLabel = computed(() => (variant.value?.availability ? props.state.labels[variant.value.availability] : ''));

onMounted(() => emit('ready', payload()));
</script>

<template>
    <div class="space-y-4">
        <fieldset v-for="option in options" :key="option.code" :data-option-axis="option.code" :data-missing="selection[option.code] == null ? '' : undefined">
            <legend class="mb-2 text-sm">
                {{ option.name }}<template v-if="selectedName(option)">: <span class="font-medium">{{ selectedName(option) }}</span></template>
            </legend>
            <select
                v-if="option.display_type === 'dropdown'"
                :name="`axis[${option.code}]`"
                class="min-h-11 max-w-full rounded-[var(--radius-theme)] border border-border px-3 text-base"
                :aria-label="option.name"
                @change="onSelect(option, $event)"
            >
                <option v-if="selection[option.code] == null" value="" selected disabled>{{ option.name }}</option>
                <option v-for="value in option.values" :key="value.id" :value="value.code" :selected="selection[option.code] === value.id">
                    {{ value.name }}<template v-if="status(option, value) === 'sold_out'"> {{ state.labels.out_of_stock_suffix }}</template>
                </option>
            </select>
            <div v-else class="flex flex-wrap gap-2">
                <label
                    v-for="value in option.values"
                    :key="value.id"
                    :title="value.name"
                    :class="[
                        'relative cursor-pointer has-[:focus-visible]:outline has-[:focus-visible]:outline-2',
                        option.display_type === 'swatch'
                            ? 'rounded-full p-1.5 ring-1 ring-border has-[:checked]:ring-2 has-[:checked]:ring-primary'
                            : 'flex min-h-11 min-w-12 flex-col items-center rounded-[var(--radius-theme)] border border-slate-300 px-3 py-2 text-sm has-[:checked]:border-primary has-[:checked]:bg-primary has-[:checked]:text-white',
                        option.display_type !== 'swatch' && status(option, value) === 'sold_out' && 'text-slate-400 line-through',
                        status(option, value) === 'unavailable' && (option.display_type === 'swatch' ? 'opacity-40' : 'border-dashed text-slate-400'),
                    ]"
                >
                    <input
                        type="radio"
                        :name="`axis[${option.code}]`"
                        :value="value.code"
                        class="sr-only"
                        :checked="selection[option.code] === value.id"
                        @change="choose(option, value.id)"
                    />
                    <template v-if="option.display_type !== 'swatch'">
                        <span class="font-medium">{{ value.name }}</span>
                    </template>
                    <span v-else-if="value.hex" class="block h-8 w-8 rounded-full border border-black/10" :style="{ background: value.hex }"></span>
                    <img v-else-if="value.image_url" :src="value.image_url" alt="" class="block h-8 w-8 rounded-full object-cover" width="32" height="32" loading="lazy" />
                    <span v-else class="flex h-8 min-w-8 items-center justify-center rounded-full px-2 text-xs">{{ value.name }}</span>
                    <span
                        v-if="option.display_type === 'swatch' && status(option, value) === 'sold_out'"
                        aria-hidden="true"
                        class="pointer-events-none absolute inset-0 m-auto h-px w-9 -rotate-45 bg-slate-500"
                    ></span>
                    <span class="sr-only">
                        {{ value.name }}
                        <template v-if="status(option, value) === 'sold_out'">{{ state.labels.out_of_stock_suffix }}</template>
                        <template v-else-if="status(option, value) === 'unavailable'">{{ state.labels.unavailable_suffix }}</template>
                    </span>
                </label>
            </div>
        </fieldset>
        <input v-if="variant && variant.purchasable" type="hidden" name="variant_id" :value="variant.id" />
        <p v-if="variant" class="text-sm text-accent" aria-live="polite" data-variant-status>
            {{ state.labels.sku.replace(':sku', variant.sku) }}
            <template v-if="availabilityLabel"> · <span :class="variant.availability === 'out_of_stock' ? 'text-red-600' : ''">{{ availabilityLabel }}</span></template>
        </p>
    </div>
</template>
