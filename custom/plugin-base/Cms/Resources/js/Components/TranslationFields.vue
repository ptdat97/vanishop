<script setup lang="ts">
import { t } from '@admin/i18n';
import FormField from '@admin/Components/FormField.vue';
import RichTextField from '@admin/Components/RichTextField.vue';
import { useStoreLocales } from '@admin/locales';
import { slugify } from '@admin/slug';
import { inputClass } from '@admin/styles';
import type { ContentTranslation } from '../translations';

/** Bản dịch của trang, bài viết, chuyên mục: một khối gập cho mỗi ngôn ngữ khác ngôn ngữ mặc định. */
const translations = defineModel<Record<string, ContentTranslation>>({ required: true });
const props = defineProps<{ kind: 'pages' | 'posts' | 'categories'; baseSlug: string; errors: Record<string, string | undefined>; disabled?: boolean }>();

const { locales, defaultLocale } = useStoreLocales();
const others = locales.filter(({ code }) => code !== defaultLocale);
const isCategory = props.kind === 'categories';
const initiallyTranslated = Object.fromEntries(others.map(({ code }) => [code, translations.value[code].title !== '']));
const hasError = (locale: string) => Object.keys(props.errors).some((key) => key.startsWith(`translations.${locale}.`));
</script>

<template>
    <div v-if="others.length" class="space-y-4">
        <details v-for="{ code, label } in others" :key="code" class="rounded-lg border border-slate-200 bg-white p-5" :open="initiallyTranslated[code] || hasError(code)" :data-cms-translation="code">
            <summary class="cursor-pointer text-sm font-medium">
                {{ t('vani-cms::admin.translations.heading', { language: label }) }}
                <span class="ml-2 font-normal text-slate-500">{{ translations[code].title ? t('vani-cms::admin.translations.translated') : t('vani-cms::admin.translations.missing') }}</span>
            </summary>
            <div class="mt-4 space-y-4">
                <p class="text-xs text-slate-500">{{ t('vani-cms::admin.translations.hint') }}</p>
                <FormField :label="isCategory ? t('vani-cms::admin.translations.name') : t('vani-cms::admin.translations.title')" :error="errors[`translations.${code}.title`]">
                    <input v-model="translations[code].title" :class="inputClass" :maxlength="isCategory ? 120 : 200" :lang="code" :disabled="disabled" />
                </FormField>
                <FormField :label="t('vani-cms::admin.translations.slug')" :hint="t('vani-cms::admin.translations.slug_hint')" :error="errors[`translations.${code}.slug`]">
                    <input v-model="translations[code].slug" :class="inputClass" maxlength="120" :placeholder="slugify(translations[code].title) || baseSlug" :disabled="disabled" @blur="translations[code].slug = slugify(translations[code].slug)" />
                </FormField>
                <FormField v-if="kind === 'posts'" :label="t('vani-cms::admin.translations.summary')" :error="errors[`translations.${code}.excerpt`]">
                    <textarea v-model="translations[code].excerpt" :class="inputClass" rows="2" maxlength="500" :lang="code" :disabled="disabled" />
                </FormField>
                <FormField :label="isCategory ? t('vani-cms::admin.translations.description') : t('vani-cms::admin.translations.content')" :error="errors[`translations.${code}.body`]">
                    <RichTextField v-model="translations[code].body" :label="isCategory ? t('vani-cms::admin.translations.description') : t('vani-cms::admin.translations.content')" :rows="isCategory ? 2 : 12" :disabled="disabled" />
                </FormField>
                <FormField :label="t('vani-cms::admin.translations.seo_title')" :error="errors[`translations.${code}.meta_title`]">
                    <input v-model="translations[code].meta_title" :class="inputClass" maxlength="200" :lang="code" :disabled="disabled" />
                </FormField>
                <FormField :label="t('vani-cms::admin.translations.seo_description')" :error="errors[`translations.${code}.meta_description`]">
                    <textarea v-model="translations[code].meta_description" :class="inputClass" rows="2" maxlength="300" :lang="code" :disabled="disabled" />
                </FormField>
            </div>
        </details>
    </div>
</template>
