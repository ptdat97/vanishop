<script setup lang="ts">
import CloseIcon from '@admin/Components/CloseIcon.vue';
import RichTextField from '@admin/Components/RichTextField.vue';
import { t } from '@admin/i18n';
import { useAdminForm } from '@admin/forms';
import ExtensionFormSections from '@admin/Components/Extensions/ExtensionFormSections.vue';
import FormField from '@admin/Components/FormField.vue';
import MediaField from '@admin/Components/Media/MediaField.vue';
import MoneyInput from '@admin/Components/MoneyInput.vue';
import MultiSelect from '@admin/Components/MultiSelect.vue';
import Select from '@admin/Components/Select.vue';
import { confirmAction } from '@admin/confirm';
import { postJson } from '@admin/http';
import { labelOptions, recordOptions } from '@admin/options';
import { inputClass, secondaryButton } from '@admin/styles';
import { initialExtensionValues, type ExtensionSection } from '@admin/types';
import { translationsFor, useStoreLocales } from '@admin/locales';
import { slugify } from '@admin/slug';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import LocaleTabs from '../../Components/Taxonomy/LocaleTabs.vue';
import SeoFields from '../../Components/Taxonomy/SeoFields.vue';
import TaxonomyFormLayout from '../../Components/Taxonomy/TaxonomyFormLayout.vue';
import type { CatalogLabels, Translations } from '../../types';

type Fields = 'name' | 'slug' | 'description' | 'meta_title' | 'meta_description';
type ConditionType = 'category' | 'brand' | 'attribute' | 'option' | 'new_within_days' | 'price';
type Condition = { type: ConditionType; ids?: number[]; attribute_id?: number; option_type_id?: number; tokens?: string[]; days?: number; min?: number | null; max?: number | null };
type Rules = { match: 'all' | 'any'; conditions: Condition[]; in_stock_only: boolean; include: string; exclude: string };
type EditableCondition = { type: ConditionType; ids: number[]; attribute_id: number | null; option_type_id: number | null; tokens: string[]; days: number; min: number | null; max: number | null };
type ValueGroup<T> = { id: number; label: string; values: Array<{ id: T; label: string }> };
type Preview = { total: number; products: Array<{ code: string; name: string | null }> };

const props = defineProps<{
    baseUrl: string;
    labels: CatalogLabels;
    previewUrl: string;
    productsUrl: string | null;
    ruleOptions: Record<'categories' | 'brands', Array<{ id: number; label: string }>> & { attributes: ValueGroup<number>[]; options: ValueGroup<string>[] };
    collection: null | {
        id: number;
        slug: string;
        status: string;
        position: number;
        image_media_id: number | null;
        image_mobile_media_id: number | null;
        lock_version: number;
        translations: Translations<Fields>;
        product_codes: string;
        rules: Rules | null;
        products_count: number;
    };
    extensionSections: ExtensionSection[];
}>();

const baseUrl = computed(() => props.baseUrl);
const MAX_CONDITIONS = 10;

function editable(condition: Condition): EditableCondition {
    return { type: condition.type, ids: condition.ids ?? [], attribute_id: condition.attribute_id ?? null, option_type_id: condition.option_type_id ?? null, tokens: condition.tokens ?? [], days: condition.days ?? 30, min: condition.min ?? null, max: condition.max ?? null };
}

/** Chỉ gửi khoá của loại điều kiện (server từ chối khoá thừa/rỗng). */
function payload(condition: EditableCondition): Condition {
    switch (condition.type) {
        case 'attribute':
            return { type: 'attribute', attribute_id: condition.attribute_id ?? 0, ids: condition.ids };
        case 'option':
            return { type: 'option', option_type_id: condition.option_type_id ?? 0, tokens: condition.tokens };
        case 'new_within_days':
            return { type: 'new_within_days', days: condition.days };
        case 'price':
            return { type: 'price', min: condition.min, max: condition.max };
        default:
            return { type: condition.type, ids: condition.ids };
    }
}
const { locales, defaultLocale } = useStoreLocales();
const locale = ref(defaultLocale);
const title = computed(() => (props.collection ? t('catalog::admin.collections.edit') : t('catalog::admin.collections.add')));

const emptyTranslation = { name: '', slug: '', description: '', meta_title: '', meta_description: '' };
const { form, save } = useAdminForm({
    slug: props.collection?.slug ?? '',
    status: props.collection?.status ?? 'active',
    position: props.collection?.position ?? 0,
    image_media_id: props.collection?.image_media_id ?? null,
    image_mobile_media_id: props.collection?.image_mobile_media_id ?? null,
    lock_version: props.collection?.lock_version ?? null,
    translations: translationsFor(locales, emptyTranslation, props.collection?.translations),
    product_codes: props.collection?.product_codes ?? '',
    mode: props.collection?.rules ? 'automatic' : 'manual',
    rules: {
        match: props.collection?.rules?.match ?? 'all',
        conditions: (props.collection?.rules?.conditions ?? [{ type: 'category' }]).map(editable),
        in_stock_only: props.collection?.rules?.in_stock_only ?? false,
        include: props.collection?.rules?.include ?? '',
        exclude: props.collection?.rules?.exclude ?? '',
    },
    extensions: initialExtensionValues(props.extensionSections),
}, { lockVersion: () => props.collection?.lock_version });
const errors = computed(() => form.errors as Record<string, string | undefined>);
/** Lỗi của điều kiện thứ `index` (cả lỗi của ô con: số ngày, giá, giá trị…). */
function conditionError(index: number): string | undefined {
    const prefix = `rules.conditions.${index}`;
    return Object.entries(errors.value).find(([key, message]) => message && (key === prefix || key.startsWith(`${prefix}.`)))?.[1];
}
/** Lỗi chung của điều kiện chưa hiện ở ô nào (thiếu điều kiện…); lỗi từng điều kiện, thêm/loại tay hiện tại chỗ. */
const ruleErrors = computed(() => [...new Set(Object.entries(errors.value)
    .filter(([key, message]) => message && (key === 'rules' || key === 'rules.conditions' || key === 'rules.match'))
    .map(([, message]) => message))]);
const modeOptions = computed(() => [
    { value: 'manual', label: t('catalog::admin.collections.manual') },
    { value: 'automatic', label: t('catalog::admin.collections.automatic') },
]);
const matchOptions = computed(() => [
    { value: 'all' as const, label: t('catalog::admin.collections.match_all') },
    { value: 'any' as const, label: t('catalog::admin.collections.match_any') },
]);
const typeOptions = computed(() => [
    { value: 'category' as const, label: t('catalog::admin.collections.rule_categories') },
    { value: 'brand' as const, label: t('catalog::admin.collections.rule_brands') },
    ...(props.ruleOptions.attributes.length ? [{ value: 'attribute' as const, label: t('catalog::admin.collections.rule_attribute') }] : []),
    ...(props.ruleOptions.options.length ? [{ value: 'option' as const, label: t('catalog::admin.collections.rule_option') }] : []),
    { value: 'new_within_days' as const, label: t('catalog::admin.collections.rule_new_within_days') },
    { value: 'price' as const, label: t('catalog::admin.collections.rule_price') },
]);
const attributeOptions = computed(() => recordOptions(props.ruleOptions.attributes));
const optionTypeOptions = computed(() => recordOptions(props.ruleOptions.options));
const attributeValues = (attributeId: number | null) => recordOptions(props.ruleOptions.attributes.find((attribute) => attribute.id === attributeId)?.values ?? []);
const optionTokens = (typeId: number | null) => (props.ruleOptions.options.find((type) => type.id === typeId)?.values ?? []).map((value) => ({ value: value.id, label: value.label }));

function changeType(condition: EditableCondition, type: ConditionType): void {
    Object.assign(condition, editable({ type }));
}

function addCondition(): void {
    form.rules.conditions.push(editable({ type: 'category' }));
}

function removeCondition(index: number): void {
    if (form.rules.conditions.length > 1) {
        form.rules.conditions.splice(index, 1);
    }
}

/** Điều kiện đã nhập đủ để server chấp nhận — chỉ tự xem trước khi mọi điều kiện đủ. */
function complete(condition: EditableCondition): boolean {
    switch (condition.type) {
        case 'attribute':
            return condition.attribute_id !== null && condition.ids.length > 0;
        case 'option':
            return condition.option_type_id !== null && condition.tokens.length > 0;
        case 'new_within_days':
            return Number.isInteger(condition.days) && condition.days >= 1 && condition.days <= 365;
        case 'price':
            return (condition.min !== null || condition.max !== null) && (condition.min === null || condition.max === null || condition.min <= condition.max);
        default:
            return condition.ids.length > 0;
    }
}

// Chuyển bộ sưu tập thủ công sang tự động: giữ sản phẩm đang có bằng danh sách "luôn thêm".
watch(() => form.mode, (mode) => {
    if (mode === 'automatic' && !props.collection?.rules && form.rules.include.trim() === '' && form.product_codes.trim() !== '') {
        form.rules.include = form.product_codes;
    }
});

const rulesPayload = computed(() => ({ ...form.rules, conditions: form.rules.conditions.map(payload) }));
const canPreview = computed(() => form.rules.conditions.length > 0 && form.rules.conditions.every(complete));
const rulesKey = computed(() => JSON.stringify([form.mode, rulesPayload.value]));
const previewState = ref<{ key: string; result?: Preview; error?: string } | null>(null);
/** Kết quả xem trước gần nhất; `stale` khi điều kiện đã đổi sau lần xem (đang chờ/đang tải lại). */
const preview = computed(() => previewState.value === null ? null : { ...previewState.value, stale: previewState.value.key !== rulesKey.value });
const previewing = ref(false);

// Tự xem trước khi điều kiện đổi và đã nhập đủ (chờ người dùng ngừng gõ).
let previewTimer: ReturnType<typeof setTimeout> | undefined;
watch(rulesKey, () => {
    clearTimeout(previewTimer);
    if (form.mode === 'automatic' && canPreview.value) {
        previewTimer = setTimeout(() => void previewRules(), 600);
    }
}, { immediate: true });
onBeforeUnmount(() => clearTimeout(previewTimer));

async function previewRules(): Promise<void> {
    if (!canPreview.value) return;

    const key = rulesKey.value;
    previewing.value = true;
    try {
        const result = await postJson<Preview>(props.previewUrl, { rules: rulesPayload.value });
        if (key === rulesKey.value) previewState.value = { key, result };
    } catch (error) {
        if (key === rulesKey.value) previewState.value = { key, error: error instanceof Error ? error.message : t('catalog::admin.collections.preview_failed') };
    } finally {
        previewing.value = false;
    }
}

function submit(): void {
    form.transform(({ mode, ...data }) => ({ ...data, rules: mode === 'automatic' ? rulesPayload.value : null, product_codes: mode === 'manual' ? data.product_codes : '' }));
    if (props.collection) {
        save('put', `${baseUrl.value}/${props.collection.id}`);
    } else {
        save('post', baseUrl.value);
    }
}

async function destroy(): Promise<void> {
    if (props.collection && (await confirmAction({ title: t('catalog::admin.collections.delete_confirm'), message: t('catalog::admin.collections.delete_message'), confirmLabel: t('catalog::admin.taxonomy.delete'), tone: 'danger' })) !== false) {
        router.delete(`${baseUrl.value}/${props.collection.id}`);
    }
}
</script>

<template>
    <Head :title="title" />
    <TaxonomyFormLayout :title="title" :back-url="baseUrl" :processing="form.processing" :dirty="form.isDirty" :can-delete="collection !== null" @submit="submit" @delete="destroy">
        <div class="space-y-4 rounded-lg border border-slate-200 bg-white p-5">
            <LocaleTabs v-model="locale" :locales="locales" />
            <FormField :label="t('catalog::admin.taxonomy.name')" :error="errors[`translations.${locale}.name`]" :required="locale === defaultLocale">
                <input v-model="form.translations[locale].name" :class="inputClass" type="text" />
            </FormField>
            <FormField v-if="locale !== defaultLocale" :label="t('catalog::admin.taxonomy.slug_language')" :hint="t('catalog::admin.taxonomy.slug_language_hint')" :error="errors[`translations.${locale}.slug`]">
                <div class="flex gap-2">
                    <input v-model="form.translations[locale].slug" :class="inputClass" :placeholder="slugify(form.translations[locale].name ?? '') || form.slug" />
                    <button type="button" :class="secondaryButton" :disabled="!form.translations[locale].name" @click="form.translations[locale].slug = slugify(form.translations[locale].name ?? '')">{{ t('catalog::admin.taxonomy.generate_from_name') }}</button>
                </div>
            </FormField>
            <FormField :label="t('catalog::admin.taxonomy.description')" :error="errors[`translations.${locale}.description`]">
                <RichTextField v-model="form.translations[locale].description" :label="t('catalog::admin.taxonomy.description')" :rows="4" />
            </FormField>
        </div>
        <div class="space-y-4 rounded-lg border border-slate-200 bg-white p-5">
            <FormField for="collection-membership" :label="t('catalog::admin.collections.membership')">
                <Select id="collection-membership" v-model="form.mode" :options="modeOptions" />
            </FormField>
            <FormField v-if="form.mode === 'manual'" :label="t('catalog::admin.collections.product_codes')" :hint="t('catalog::admin.collections.product_codes_hint')" :error="errors.product_codes">
                <textarea v-model="form.product_codes" :class="inputClass" class="font-mono" rows="8" />
            </FormField>
            <template v-else>
                <p class="text-sm text-slate-600">{{ t('catalog::admin.collections.rules_hint') }}</p>
                <FormField v-if="form.rules.conditions.length > 1" for="collection-rule-match" :label="t('catalog::admin.collections.match')">
                    <Select id="collection-rule-match" v-model="form.rules.match" :options="matchOptions" />
                </FormField>
                <div v-for="(condition, index) in form.rules.conditions" :key="index" class="space-y-3 rounded-md border border-slate-200 p-3" data-collection-condition>
                    <div class="flex items-end gap-2">
                        <FormField class="flex-1" :for="`collection-condition-${index}`" :label="t('catalog::admin.collections.condition_type')" :error="conditionError(index)">
                            <Select :id="`collection-condition-${index}`" :model-value="condition.type" :options="typeOptions" @update:model-value="changeType(condition, $event)" />
                        </FormField>
                        <button type="button" :class="secondaryButton" :aria-label="t('catalog::admin.collections.remove_condition')" :disabled="form.rules.conditions.length === 1" data-remove-condition @click="removeCondition(index)"><CloseIcon class="my-0.5 size-4" /></button>
                    </div>
                    <FormField v-if="condition.type === 'category'" :for="`collection-condition-${index}-ids`" :label="t('catalog::admin.collections.rule_categories')" :hint="t('catalog::admin.collections.rule_categories_hint')">
                        <MultiSelect :id="`collection-condition-${index}-ids`" v-model="condition.ids" :options="recordOptions(ruleOptions.categories)" />
                    </FormField>
                    <FormField v-else-if="condition.type === 'brand'" :for="`collection-condition-${index}-ids`" :label="t('catalog::admin.collections.rule_brands')">
                        <MultiSelect :id="`collection-condition-${index}-ids`" v-model="condition.ids" :options="recordOptions(ruleOptions.brands)" />
                    </FormField>
                    <div v-else-if="condition.type === 'attribute'" class="grid gap-3 sm:grid-cols-2">
                        <FormField :for="`collection-condition-${index}-attribute`" :label="t('catalog::admin.collections.rule_attribute')">
                            <Select :id="`collection-condition-${index}-attribute`" :model-value="condition.attribute_id" :options="attributeOptions" :placeholder="t('catalog::admin.collections.choose')" @update:model-value="condition.attribute_id = $event; condition.ids = []" />
                        </FormField>
                        <FormField :for="`collection-condition-${index}-ids`" :label="t('catalog::admin.collections.rule_values')">
                            <MultiSelect :id="`collection-condition-${index}-ids`" v-model="condition.ids" :options="attributeValues(condition.attribute_id)" :disabled="condition.attribute_id === null" />
                        </FormField>
                    </div>
                    <div v-else-if="condition.type === 'option'" class="grid gap-3 sm:grid-cols-2">
                        <FormField :for="`collection-condition-${index}-option`" :label="t('catalog::admin.collections.rule_option')">
                            <Select :id="`collection-condition-${index}-option`" :model-value="condition.option_type_id" :options="optionTypeOptions" :placeholder="t('catalog::admin.collections.choose')" @update:model-value="condition.option_type_id = $event; condition.tokens = []" />
                        </FormField>
                        <FormField :for="`collection-condition-${index}-tokens`" :label="t('catalog::admin.collections.rule_values')">
                            <MultiSelect :id="`collection-condition-${index}-tokens`" v-model="condition.tokens" :options="optionTokens(condition.option_type_id)" :disabled="condition.option_type_id === null" />
                        </FormField>
                    </div>
                    <div v-else-if="condition.type === 'price'" class="space-y-1">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <FormField :label="t('catalog::admin.collections.rule_price_min')">
                                <MoneyInput v-model="condition.min" data-price-min />
                            </FormField>
                            <FormField :label="t('catalog::admin.collections.rule_price_max')">
                                <MoneyInput v-model="condition.max" data-price-max />
                            </FormField>
                        </div>
                        <p class="text-xs text-slate-500">{{ t('catalog::admin.collections.rule_price_hint') }}</p>
                    </div>
                    <FormField v-else :for="`collection-condition-${index}-days`" :label="t('catalog::admin.collections.rule_days')" :hint="t('catalog::admin.collections.rule_days_hint')">
                        <input :id="`collection-condition-${index}-days`" v-model.number="condition.days" :class="inputClass" type="number" min="1" max="365" />
                    </FormField>
                </div>
                <button v-if="form.rules.conditions.length < MAX_CONDITIONS" type="button" :class="secondaryButton" data-add-condition @click="addCondition">{{ t('catalog::admin.collections.add_condition') }}</button>
                <label class="flex items-center gap-2 text-sm"><input v-model="form.rules.in_stock_only" type="checkbox" data-in-stock-only /> {{ t('catalog::admin.collections.in_stock_only') }}</label>
                <div class="grid gap-3 sm:grid-cols-2">
                    <FormField :label="t('catalog::admin.collections.include')" :hint="t('catalog::admin.collections.include_hint')" :error="errors['rules.include']">
                        <textarea v-model="form.rules.include" :class="inputClass" class="font-mono" rows="4" data-rule-include />
                    </FormField>
                    <FormField :label="t('catalog::admin.collections.exclude')" :hint="t('catalog::admin.collections.exclude_hint')" :error="errors['rules.exclude']">
                        <textarea v-model="form.rules.exclude" :class="inputClass" class="font-mono" rows="4" data-rule-exclude />
                    </FormField>
                </div>
                <p v-for="error in ruleErrors" :key="error" class="text-sm text-red-600" role="alert">{{ error }}</p>
                <div class="flex flex-wrap items-center gap-3">
                    <button type="button" :class="secondaryButton" :disabled="!canPreview || previewing" data-collection-preview @click="previewRules">
                        {{ previewing ? t('catalog::admin.collections.previewing') : t('catalog::admin.collections.preview_rules') }}
                    </button>
                    <span v-if="!canPreview" class="text-xs text-slate-500" data-preview-incomplete>{{ t('catalog::admin.collections.preview_incomplete') }}</span>
                </div>
                <p v-if="preview?.error && !preview.stale" class="text-sm text-red-600" role="alert">{{ preview.error }}</p>
                <div v-if="preview?.result" class="space-y-2 rounded-md border border-slate-200 bg-slate-50 p-3 text-sm transition-opacity" :class="{ 'opacity-50': preview.stale }" aria-live="polite" :aria-busy="preview.stale" data-collection-preview-result>
                    <p>{{ t('catalog::admin.collections.preview_count', { count: preview.result.total }) }}</p>
                    <ul v-if="preview.result.products.length" class="max-h-48 space-y-1 overflow-auto">
                        <li v-for="product in preview.result.products" :key="product.code">
                            <span class="font-mono">{{ product.code }}</span><span v-if="product.name"> · {{ product.name }}</span>
                        </li>
                    </ul>
                    <p v-if="preview.result.total > preview.result.products.length" class="text-xs text-slate-500">
                        {{ t('catalog::admin.collections.preview_limit', { shown: preview.result.products.length }) }}
                    </p>
                </div>
            </template>
            <p v-if="collection" class="text-xs text-slate-500">
                {{ t('catalog::admin.collections.saved_count', { count: collection.products_count }) }}
                <Link v-if="productsUrl" :href="productsUrl" class="ml-1 text-indigo-700 underline-offset-2 hover:underline" data-collection-products>{{ t('catalog::admin.collections.view_products') }}</Link>
            </p>
        </div>
        <SeoFields v-model:title="form.translations[locale].meta_title" v-model:description="form.translations[locale].meta_description" :title-error="errors[`translations.${locale}.meta_title`]" :description-error="errors[`translations.${locale}.meta_description`]" />
        <ExtensionFormSections v-model="form.extensions" :sections="extensionSections" :errors="errors" />

        <template #aside>
            <FormField :label="t('catalog::admin.taxonomy.slug')" :hint="t('catalog::admin.taxonomy.slug_hint')" :error="errors.slug" required>
                <div class="flex gap-2">
                    <input v-model="form.slug" :class="inputClass" type="text" />
                    <button v-if="!collection" type="button" :class="secondaryButton" :disabled="!form.translations[defaultLocale].name" @click="form.slug = slugify(form.translations[defaultLocale].name ?? '')">{{ t('catalog::admin.taxonomy.generate_from_name') }}</button>
                </div>
            </FormField>
            <div class="grid grid-cols-2 gap-4">
                <FormField :label="t('catalog::admin.taxonomy.status')" :error="errors.status">
                    <Select v-model="form.status" :options="labelOptions(labels.visibility)" />
                </FormField>
                <FormField :label="t('catalog::admin.taxonomy.order')" :error="errors.position" required>
                    <input v-model.number="form.position" :class="inputClass" type="number" min="0" />
                </FormField>
            </div>
            <FormField :label="t('catalog::admin.taxonomy.image')" :hint="t('catalog::admin.collections.image_hint')" :error="errors.image_media_id">
                <MediaField v-model="form.image_media_id" :label="t('catalog::admin.taxonomy.image')" />
            </FormField>
            <FormField :label="t('storefront::admin.responsive_images.mobile')" :error="errors.image_mobile_media_id">
                <MediaField v-model="form.image_mobile_media_id" :label="t('storefront::admin.responsive_images.mobile')" />
            </FormField>
        </template>
    </TaxonomyFormLayout>
</template>
