<script setup lang="ts">
import { t } from '@admin/i18n';
import AdminButton from '@admin/Components/AdminButton.vue';
import AdminPanel from '@admin/Components/AdminPanel.vue';
import DataTable from '@admin/Components/DataTable.vue';
import FormField from '@admin/Components/FormField.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Select from '@admin/Components/Select.vue';
import { confirmAction } from '@admin/confirm';
import { inputClass } from '@admin/styles';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Size = { name: string; label: string; width: number; height: number | null; crop: boolean };
type CustomSize = { code: string; label: string; width: number | ''; height: number | '' | null; crop: boolean };
type Named = { name: string; label: string; plugin: string | null; default: Size; current: Size; overridden: boolean };

const props = defineProps<{
    widths: number[];
    productWidths: number[] | null;
    productRatio: string;
    ratios: Array<{ value: string; label: string }>;
    quality: number;
    named: Named[];
    customSizes: CustomSize[];
    limits: { min: number; max: number; widths: number; customSizes: number };
    urls: { save: string; flush: string; library: string };
    canManage: boolean;
}>();

const widthsText = ref(props.widths.join(', '));
const overrides = ref<Record<string, { width: number; height: number | null; crop: boolean }>>(
    Object.fromEntries(props.named.map((size) => [size.name, { width: size.current.width, height: size.current.height, crop: size.current.crop }])),
);
const inheritProductWidths = ref(props.productWidths === null);
const productWidthsText = ref((props.productWidths ?? props.widths).join(', '));
let nextCustomId = 0;
const customSizes = ref(props.customSizes.map((size) => ({ ...size, id: nextCustomId++ })));

const form = useForm({
    widths: [] as (number | null)[],
    product_widths: null as (number | null)[] | null,
    product_ratio: props.productRatio,
    quality: props.quality,
    overrides: {} as Record<string, { width: number; height: number | null; crop: boolean }>,
    custom_sizes: [] as CustomSize[],
});
const errors = computed(() => form.errors as Record<string, string | undefined>);

function parseWidths(text: string): (number | null)[] {
    return text.split(/[\s,;]+/).filter(Boolean).map((value) => /^\d+$/.test(value) ? Number(value) : null);
}

function widthError(field: 'widths' | 'product_widths'): string | undefined {
    return errors.value[field] ?? Object.entries(errors.value).find(([key]) => key.startsWith(`${field}.`))?.[1];
}

const productDimensions = computed(() => {
    const [w, h] = form.product_ratio === 'original' ? [0, 0] : form.product_ratio.split(':').map(Number);
    const widths = parseWidths(inheritProductWidths.value ? widthsText.value : productWidthsText.value)
        .filter((width): width is number => width !== null && width >= props.limits.min && width <= props.limits.max);
    return [...new Set(widths)].sort((a, b) => a - b)
        .map((width) => ({ width, height: w ? Math.round((width * h) / w) : null }));
});
const preview = computed(() => productDimensions.value.filter(({ height }) => height === null || height <= props.limits.max));
const hasOversizedProductHeight = computed(() => preview.value.length !== productDimensions.value.length);

function addCustomSize(): void {
    customSizes.value.push({ id: nextCustomId++, code: '', label: '', width: 800, height: null, crop: false });
}

const namedColumns = [
    { key: 'label', label: t('catalog::admin.media_sizes.size') },
    { key: 'plugin', label: t('catalog::admin.media_sizes.declared') },
    { key: 'size', label: t('catalog::admin.media_sizes.width_height_px') },
    { key: 'crop', label: t('catalog::admin.media_sizes.crop') },
    { key: 'reset', label: '', align: 'right' as const },
];

function reset(size: Named): void {
    overrides.value[size.name] = { width: size.default.width, height: size.default.height, crop: size.default.crop };
}

function save(): void {
    // Không có chiều cao thì không cắt khung được (thu theo tỉ lệ gốc).
    const sizes = Object.fromEntries(Object.entries(overrides.value).map(([name, size]) => [name, { ...size, height: size.height || null, crop: Boolean(size.height) && size.crop }]));
    form.transform((data) => ({
        ...data,
        widths: parseWidths(widthsText.value),
        product_widths: inheritProductWidths.value ? null : parseWidths(productWidthsText.value),
        overrides: sizes,
        custom_sizes: customSizes.value.map(({ code, label, width, height, crop }) => ({
            code, label, width, height: height === '' ? null : height, crop,
        })),
    })).put(props.urls.save, { preserveScroll: true });
}

async function flush(): Promise<void> {
    const confirmed = await confirmAction({
        title: t('catalog::admin.media_sizes.clear_whole_image_cache'),
        message: t('catalog::admin.media_sizes.thumbnails_regenerated_gradually_people_view'),
        confirmLabel: t('catalog::admin.media_sizes.clear_cache'),
        tone: 'danger',
    });
    if (confirmed !== false) router.post(props.urls.flush, {}, { preserveScroll: true });
}
</script>

<template>
    <div>
        <Head :title="t('catalog::admin.media_sizes.image_sizes')" />
        <PageHeader :title="t('catalog::admin.media_sizes.image_sizes')" :subtitle="t('catalog::admin.media_sizes.thumbnails_generated_first_view_then')">
            <AdminButton as-child><Link :href="urls.library">{{ t('catalog::admin.media_sizes.media_library') }}</Link></AdminButton>
            <AdminButton v-if="canManage" @click="flush">{{ t('catalog::admin.media_sizes.clear_image_cache') }}</AdminButton>
        </PageHeader>

        <form class="grid max-w-4xl gap-6" @submit.prevent="save">
            <AdminPanel as="section" class="grid gap-4 p-5 md:grid-cols-2">
                <FormField for="product-image-ratio" :label="t('catalog::admin.media_sizes.product_image_ratio')" :hint="t('catalog::admin.media_sizes.product_gallery_images_cropped_centred')" :error="errors.product_ratio">
                    <Select id="product-image-ratio" v-model="form.product_ratio" :options="ratios" :disabled="!canManage" />
                </FormField>
                <FormField for="image-quality" :label="t('catalog::admin.media_sizes.quality_30_100')" :hint="t('catalog::admin.media_sizes.text_80_balances_file_size_sharpness')" :error="errors.quality" required>
                    <input id="image-quality" v-model.number="form.quality" type="number" min="30" max="100" :class="inputClass" :disabled="!canManage" />
                </FormField>
                <FormField for="image-widths" :label="t('catalog::admin.media_sizes.widths_px_most_widths', { widths: limits.widths })" :hint="t('catalog::admin.media_sizes.separated_commas_browsers_pick_version')" :error="widthError('widths')" class="md:col-span-2">
                    <input id="image-widths" v-model="widthsText" :class="inputClass" placeholder="160, 400, 800, 1600" :disabled="!canManage" />
                </FormField>
                <label class="flex items-center gap-2 text-sm md:col-span-2">
                    <input v-model="inheritProductWidths" type="checkbox" :disabled="!canManage" />
                    {{ t('catalog::admin.media_sizes.inherit_product_widths') }}
                </label>
                <FormField v-if="!inheritProductWidths" for="product-image-widths" :label="t('catalog::admin.media_sizes.product_widths')" :error="widthError('product_widths')" class="md:col-span-2">
                    <input id="product-image-widths" v-model="productWidthsText" :class="inputClass" :disabled="!canManage" />
                </FormField>
                <p class="flex flex-wrap items-center gap-2 text-sm text-slate-600 md:col-span-2" data-product-sizes>
                    {{ t('catalog::admin.media_sizes.product_images') }}
                    <span v-for="size in preview" :key="size.width" class="rounded bg-slate-100 px-2 py-0.5 font-mono text-xs">{{ size.width }}×{{ size.height ?? '…' }}</span>
                </p>
                <p v-if="hasOversizedProductHeight" class="text-sm text-amber-800 md:col-span-2">
                    {{ t('catalog::admin.media_sizes.product_height_limit', { max: limits.max }) }}
                </p>
            </AdminPanel>

            <AdminPanel as="section" class="space-y-4 p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-medium">{{ t('catalog::admin.media_sizes.custom_sizes') }}</h2>
                        <p class="mt-1 text-sm text-slate-500">{{ t('catalog::admin.media_sizes.custom_sizes_help') }}</p>
                    </div>
                    <AdminButton v-if="canManage" :disabled="customSizes.length >= limits.customSizes" @click="addCustomSize">
                        {{ t('catalog::admin.media_sizes.add_custom_size') }}
                    </AdminButton>
                </div>
                <p v-if="errors.custom_sizes" class="text-sm text-red-600">{{ errors.custom_sizes }}</p>
                <div v-for="(size, index) in customSizes" :key="size.id" class="grid items-start gap-3 border-t border-slate-200 pt-4 sm:grid-cols-2 lg:grid-cols-4">
                    <FormField :for="`custom-size-${size.id}-label`" :label="t('catalog::admin.media_sizes.custom_label')" :error="errors[`custom_sizes.${index}.label`]" required>
                        <input :id="`custom-size-${size.id}-label`" v-model="size.label" :class="inputClass" maxlength="100" required :disabled="!canManage" />
                    </FormField>
                    <FormField :for="`custom-size-${size.id}-code`" :label="t('catalog::admin.media_sizes.custom_code')" :error="errors[`custom_sizes.${index}.code`]" required>
                        <input :id="`custom-size-${size.id}-code`" v-model="size.code" :class="inputClass" placeholder="banner-mobile" maxlength="48" required :disabled="!canManage" />
                    </FormField>
                    <FormField :for="`custom-size-${size.id}-width`" :label="t('catalog::admin.media_sizes.custom_width')" :error="errors[`custom_sizes.${index}.width`]" required>
                        <input :id="`custom-size-${size.id}-width`" v-model.number="size.width" :class="inputClass" type="number" :min="limits.min" :max="limits.max" required :disabled="!canManage" />
                    </FormField>
                    <FormField :for="`custom-size-${size.id}-height`" :label="t('catalog::admin.media_sizes.custom_height')" :error="errors[`custom_sizes.${index}.height`]">
                        <input :id="`custom-size-${size.id}-height`" v-model.number="size.height" :class="inputClass" type="number" :min="limits.min" :max="limits.max" :required="size.crop" :disabled="!canManage" :placeholder="t('catalog::admin.media_sizes.auto')" />
                    </FormField>
                    <div class="flex flex-wrap items-center gap-3 sm:col-span-2 lg:col-span-4">
                        <label class="flex items-center gap-2 text-sm">
                            <input v-model="size.crop" type="checkbox" :disabled="!canManage" />
                            {{ t('catalog::admin.media_sizes.crop') }}
                        </label>
                        <code v-if="size.code" class="text-xs text-slate-600">custom.{{ size.code }}</code>
                        <AdminButton v-if="canManage" variant="danger-text" class="ml-auto text-sm" @click="customSizes.splice(index, 1)">
                            {{ t('catalog::admin.media_sizes.remove_custom_size') }}
                        </AdminButton>
                    </div>
                </div>
            </AdminPanel>

            <section class="space-y-3">
                <h2 class="text-sm font-medium">{{ t('catalog::admin.media_sizes.plugin_specific_sizes') }}</h2>
                <DataTable :columns="namedColumns" :rows="named" :row-key="(row) => row.name" :row-label="(row) => row.label" :empty-text="t('catalog::admin.media_sizes.no_plugin_declares_own_sizes')">
                    <template #cell-label="{ row }">
                        <div class="font-medium">{{ row.label }}</div>
                        <div class="font-mono text-xs text-slate-500">{{ row.name }}</div>
                    </template>
                    <template #cell-plugin="{ row }">{{ row.plugin ?? 'Core' }}</template>
                    <template #cell-size="{ row }">
                        <div class="flex items-center gap-1">
                            <input v-model.number="overrides[row.name].width" type="number" :min="limits.min" :max="limits.max" :class="[inputClass, 'w-24 py-1']" :aria-label="t('catalog::admin.media_sizes.width_label', { label: row.label })" :disabled="!canManage" />
                            <span>×</span>
                            <input v-model.number="overrides[row.name].height" type="number" :min="limits.min" :max="limits.max" :class="[inputClass, 'w-24 py-1']" :placeholder="t('catalog::admin.media_sizes.auto')" :aria-label="t('catalog::admin.media_sizes.height_label', { label: row.label })" :disabled="!canManage" />
                        </div>
                        <p v-if="errors[`overrides.${row.name}`]" class="mt-1 text-xs text-red-600">{{ errors[`overrides.${row.name}`] }}</p>
                    </template>
                    <template #cell-crop="{ row }">
                        <input v-model="overrides[row.name].crop" type="checkbox" :aria-label="t('catalog::admin.media_sizes.crop_label', { label: row.label })" :disabled="!canManage || !overrides[row.name].height" />
                    </template>
                    <template #cell-reset="{ row }">
                        <AdminButton v-if="canManage" variant="text" class="text-xs" @click="reset(row)">{{ t('catalog::admin.media_sizes.default_width_height', { width: row.default.width, height: row.default.height ?? '…' }) }}</AdminButton>
                    </template>
                </DataTable>
            </section>

            <div v-if="canManage"><AdminButton type="submit" variant="primary" :disabled="form.processing">{{ t('catalog::admin.media_sizes.save') }}</AdminButton></div>
        </form>
    </div>
</template>
