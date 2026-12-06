<script setup lang="ts">
import RichTextField from '@admin/Components/RichTextField.vue';
import { t } from '@admin/i18n';
import { useAdminForm } from '@admin/forms';
import FormField from '@admin/Components/FormField.vue';
import MediaField from '@admin/Components/Media/MediaField.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Combobox from '@admin/Components/Combobox.vue';
import { getJson } from '@admin/http';
import { confirmAction } from '@admin/confirm';
import { useStoreLocales } from '@admin/locales';
import { dangerButton, inputClass, primaryButton, secondaryButton } from '@admin/styles';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';

type Texts = { title: string; markdown: string; button_text: string };
type Image = { id: number; url: string | null };

/** Banner đầu trang danh mục (store-content §3.3): nội dung theo ngôn ngữ, ảnh desktop + mobile (tuỳ chọn), nút. */
const props = defineProps<{
    banner: null | {
        id: number;
        category_id: number;
        content: Record<string, Partial<Texts>>;
        button_url: string | null;
        active: boolean;
        desktop: Image | null;
        mobile: Image | null;
    };
    categoryLabel: string | null;
    urls: { index: string; save: string; categories: string };
    can: { manage: boolean };
}>();

const { locales, defaultLocale } = useStoreLocales();
const { form, save } = useAdminForm({
    desktop_media_id: props.banner?.desktop?.id ?? (null as number | null),
    mobile_media_id: props.banner?.mobile?.id ?? (null as number | null),
    category_id: props.banner?.category_id ?? (null as number | null),
    content: Object.fromEntries(locales.map((locale) => [locale.code, { title: '', markdown: '', button_text: '', ...(props.banner?.content[locale.code] ?? {}) }])) as Record<string, Texts>,
    button_url: props.banner?.button_url ?? '',
    active: props.banner?.active ?? true,
});
const errors = computed(() => form.errors as Record<string, string | undefined>);

const categoryId = computed({
    get: () => form.category_id === null ? '' : String(form.category_id),
    set: (value: string) => { form.category_id = value === '' ? null : Number(value); },
});

async function searchCategories(term: string): Promise<Array<{ value: string; label: string }>> {
    const response = await getJson<{ data: Array<{ value: string; label: string }> }>(props.urls.categories, { q: term });
    return response.data;
}

function submit(): void {
    if (props.banner) {
        save('put', props.urls.save);
    } else {
        save('post', props.urls.save);
    }
}

async function destroy(): Promise<void> {
    if (props.banner && (await confirmAction({ title: t('vani-cms::admin.banners_form.delete_banner'), confirmLabel: t('vani-cms::admin.banners_form.delete'), tone: 'danger' })) !== false) {
        router.delete(`${props.urls.index}/${props.banner.id}`);
    }
}
</script>

<template>
    <Head :title="banner ? t('vani-cms::admin.banners_form.edit_category_banner') : t('vani-cms::admin.banners_form.add_category_banner')" />
    <PageHeader :title="banner ? (banner.content[defaultLocale]?.title || t('vani-cms::admin.banners_form.edit_category_banner')) : t('vani-cms::admin.banners_form.add_category_banner')">
        <Link :href="urls.index" :class="secondaryButton">{{ t('vani-cms::admin.banners_form.list') }}</Link>
    </PageHeader>

    <form class="grid gap-6 lg:grid-cols-[1fr_20rem]" @submit.prevent="submit">
        <div class="space-y-4">
            <section v-for="locale in locales" :key="locale.code" class="space-y-3 rounded-lg border border-slate-200 bg-white p-5">
                <h2 class="text-sm font-medium">{{ locale.label }}</h2>
                <FormField :label="t('vani-cms::admin.banners_form.title')" :error="errors[`content.${locale.code}.title`]">
                    <input v-model="form.content[locale.code].title" :class="inputClass" maxlength="160" :disabled="!can.manage" />
                </FormField>
                <FormField :label="t('vani-cms::admin.banners_form.short_text_markdown')" :error="errors[`content.${locale.code}.markdown`]">
                    <RichTextField :disabled="!can.manage" v-model="form.content[locale.code].markdown" :label="t('vani-cms::admin.banners_form.short_text_markdown')" :rows="3" />
                </FormField>
                <FormField :label="t('vani-cms::admin.banners_form.button_text')" :hint="t('vani-cms::admin.banners_form.empty_no_button')" :error="errors[`content.${locale.code}.button_text`]">
                    <input v-model="form.content[locale.code].button_text" :class="inputClass" maxlength="60" :disabled="!can.manage" />
                </FormField>
            </section>
        </div>

        <aside class="space-y-4">
            <section class="space-y-3 rounded-lg border border-slate-200 bg-white p-4">
                <FormField :label="t('vani-cms::admin.banners_form.category')" :error="errors.category_id">
                    <Combobox v-model="categoryId" :search="searchCategories" :selected-label="categoryLabel ?? undefined" :placeholder="t('vani-cms::admin.banners_form.choose_category')" :aria-label="t('vani-cms::admin.banners_form.category')" :disabled="!can.manage" />
                </FormField>
                <FormField :label="t('vani-cms::admin.banners_form.button_link')" :hint="t('vani-cms::admin.banners_form.store_path_https')" :error="errors.button_url">
                    <input v-model="form.button_url" :class="inputClass" maxlength="500" placeholder="/danh-muc/…" :disabled="!can.manage" />
                </FormField>
                <label class="flex items-center gap-2 text-sm"><input v-model="form.active" type="checkbox" :disabled="!can.manage" /> {{ t('vani-cms::admin.banners_form.active') }}</label>
                <div v-if="can.manage" class="flex gap-2">
                    <button type="submit" :class="primaryButton" :disabled="form.processing">{{ t('vani-cms::admin.banners_form.save') }}</button>
                    <button v-if="banner" type="button" :class="dangerButton" @click="destroy">{{ t('vani-cms::admin.banners_form.delete') }}</button>
                </div>
            </section>
            <section class="space-y-3 rounded-lg border border-slate-200 bg-white p-4">
                <h2 class="text-sm font-medium">{{ t('vani-cms::admin.banners_form.desktop_image') }}</h2>
                <p v-if="errors.desktop_media_id" class="text-sm text-red-600">{{ errors.desktop_media_id }}</p>
                <MediaField v-model="form.desktop_media_id" :label="t('vani-cms::admin.banners_form.desktop_image_2')" :disabled="!can.manage" />
                <p class="text-xs text-slate-500">{{ t('vani-cms::admin.banners_form.suggested_1600_480') }}</p>
            </section>
            <section class="space-y-3 rounded-lg border border-slate-200 bg-white p-4">
                <h2 class="text-sm font-medium">{{ t('vani-cms::admin.banners_form.mobile_image_optional') }}</h2>
                <MediaField v-model="form.mobile_media_id" :label="t('vani-cms::admin.banners_form.mobile_image')" :disabled="!can.manage" />
                <p class="text-xs text-slate-500">{{ t('vani-cms::admin.banners_form.not_chosen_use_desktop_image') }}</p>
            </section>
        </aside>
    </form>
</template>
