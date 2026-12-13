<script setup lang="ts">
import RichTextField from '@admin/Components/RichTextField.vue';
import { t } from '@admin/i18n';
import { useAdminForm } from '@admin/forms';
import ExtensionFormSections from '@admin/Components/Extensions/ExtensionFormSections.vue';
import FormField from '@admin/Components/FormField.vue';
import MediaField from '@admin/Components/Media/MediaField.vue';
import MultiSelect from '@admin/Components/MultiSelect.vue';
import Select from '@admin/Components/Select.vue';
import { confirmAction } from '@admin/confirm';
import { postJson } from '@admin/http';
import { labelOptions, recordOptions } from '@admin/options';
import { inputClass, secondaryButton } from '@admin/styles';
import { initialExtensionValues, type ExtensionSection } from '@admin/types';
import { translationsFor, useStoreLocales } from '@admin/locales';
import { slugify } from '@admin/slug';
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CatalogTabs from '../../Components/CatalogTabs.vue';
import LocaleTabs from '../../Components/Taxonomy/LocaleTabs.vue';
import SeoFields from '../../Components/Taxonomy/SeoFields.vue';
import TaxonomyFormLayout from '../../Components/Taxonomy/TaxonomyFormLayout.vue';
import type { CatalogLabels, NavItem, Translations } from '../../types';

type Fields = 'name' | 'slug' | 'description' | 'meta_title' | 'meta_description';
type Rules = { category_ids: number[]; brand_ids: number[] };
type Preview = { total: number; products: Array<{ code: string; name: string | null }> };

const props = defineProps<{
    nav: NavItem[];
    labels: CatalogLabels;
    previewUrl: string;
    ruleOptions: Record<'categories' | 'brands', Array<{ id: number; label: string }>>;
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

const baseUrl = computed(() => props.nav.find((item) => item.key === 'collections')?.url ?? '');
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
    rules: props.collection?.rules ?? { category_ids: [], brand_ids: [] },
    extensions: initialExtensionValues(props.extensionSections),
}, { lockVersion: () => props.collection?.lock_version });
const errors = computed(() => form.errors as Record<string, string | undefined>);
const ruleErrors = computed(() => [...new Set(Object.entries(errors.value)
    .filter(([key, message]) => message && (key === 'rules' || key.startsWith('rules.')))
    .map(([, message]) => message))]);
const modeOptions = computed(() => [
    { value: 'manual', label: t('catalog::admin.collections.manual') },
    { value: 'automatic', label: t('catalog::admin.collections.automatic') },
]);
const canPreview = computed(() => form.rules.category_ids.length > 0 || form.rules.brand_ids.length > 0);
const rulesKey = computed(() => JSON.stringify([form.mode, form.rules]));
const previewState = ref<{ key: string; result?: Preview; error?: string } | null>(null);
const preview = computed(() => previewState.value?.key === rulesKey.value ? previewState.value : null);
const previewing = ref(false);

async function previewRules(): Promise<void> {
    if (!canPreview.value || previewing.value) return;

    const key = rulesKey.value;
    previewState.value = null;
    previewing.value = true;
    try {
        const result = await postJson<Preview>(props.previewUrl, { rules: form.rules });
        previewState.value = { key, result };
    } catch (error) {
        previewState.value = { key, error: error instanceof Error ? error.message : t('catalog::admin.collections.preview_failed') };
    } finally {
        previewing.value = false;
    }
}

function submit(): void {
    form.transform(({ mode, ...data }) => ({ ...data, rules: mode === 'automatic' ? data.rules : null, product_codes: mode === 'manual' ? data.product_codes : '' }));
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
    <CatalogTabs :nav="nav" active="collections" />
    <TaxonomyFormLayout :title="title" :back-url="baseUrl" :processing="form.processing" :can-delete="collection !== null" @submit="submit" @delete="destroy">
        <div class="space-y-4 rounded-lg border border-slate-200 bg-white p-5">
            <LocaleTabs v-model="locale" :locales="locales" />
            <FormField :label="locale === defaultLocale ? t('catalog::admin.taxonomy.name_required') : t('catalog::admin.taxonomy.name')" :error="errors[`translations.${locale}.name`]">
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
                <div class="grid gap-3 sm:grid-cols-2">
                    <FormField for="collection-rule-categories" :label="t('catalog::admin.collections.rule_categories')">
                        <MultiSelect id="collection-rule-categories" v-model="form.rules.category_ids" :options="recordOptions(ruleOptions.categories)" />
                    </FormField>
                    <FormField for="collection-rule-brands" :label="t('catalog::admin.collections.rule_brands')">
                        <MultiSelect id="collection-rule-brands" v-model="form.rules.brand_ids" :options="recordOptions(ruleOptions.brands)" />
                    </FormField>
                </div>
                <p v-for="error in ruleErrors" :key="error" class="text-sm text-red-600" role="alert">{{ error }}</p>
                <button type="button" :class="secondaryButton" :disabled="!canPreview || previewing" data-collection-preview @click="previewRules">
                    {{ previewing ? t('catalog::admin.collections.previewing') : t('catalog::admin.collections.preview_rules') }}
                </button>
                <p v-if="preview?.error" class="text-sm text-red-600" role="alert">{{ preview.error }}</p>
                <div v-if="preview?.result" class="space-y-2 rounded-md border border-slate-200 bg-slate-50 p-3 text-sm" aria-live="polite" data-collection-preview-result>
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
            <p v-if="collection && !preview?.result" class="text-xs text-slate-500">{{ t('catalog::admin.taxonomy.products_count', { count: collection.products_count }) }}</p>
        </div>
        <SeoFields v-model:title="form.translations[locale].meta_title" v-model:description="form.translations[locale].meta_description" :title-error="errors[`translations.${locale}.meta_title`]" :description-error="errors[`translations.${locale}.meta_description`]" />
        <ExtensionFormSections v-model="form.extensions" :sections="extensionSections" :errors="errors" />

        <template #aside>
            <FormField :label="t('catalog::admin.taxonomy.slug')" :hint="t('catalog::admin.taxonomy.slug_hint')" :error="errors.slug">
                <div class="flex gap-2">
                    <input v-model="form.slug" :class="inputClass" type="text" />
                    <button v-if="!collection" type="button" :class="secondaryButton" :disabled="!form.translations[defaultLocale].name" @click="form.slug = slugify(form.translations[defaultLocale].name ?? '')">{{ t('catalog::admin.taxonomy.generate_from_name') }}</button>
                </div>
            </FormField>
            <div class="grid grid-cols-2 gap-4">
                <FormField :label="t('catalog::admin.taxonomy.status')" :error="errors.status">
                    <Select v-model="form.status" :options="labelOptions(labels.visibility)" />
                </FormField>
                <FormField :label="t('catalog::admin.taxonomy.order')" :error="errors.position">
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
