<script setup lang="ts">
import RichTextField from '@admin/Components/RichTextField.vue';
import { t } from '@admin/i18n';
import { useAdminForm } from '@admin/forms';
import FormField from '@admin/Components/FormField.vue';
import MediaField from '@admin/Components/Media/MediaField.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Combobox from '@admin/Components/Combobox.vue';
import Select from '@admin/Components/Select.vue';
import { getJson } from '@admin/http';
import { confirmAction } from '@admin/confirm';
import { useStoreLocales } from '@admin/locales';
import { dangerButton, inputClass, primaryButton, secondaryButton } from '@admin/styles';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

type Texts = { title: string; markdown: string; button_text: string };
type Image = { id: number; url: string | null };
type SubjectType = 'category' | 'brand' | 'collection';

/** Banner đầu trang danh mục / thương hiệu / bộ sưu tập: nội dung theo ngôn ngữ, ảnh desktop + mobile (tuỳ chọn), nút. */
const props = defineProps<{
    banner: null | {
        id: number;
        subject_type: SubjectType;
        subject_id: number;
        content: Record<string, Partial<Texts>>;
        button_url: string | null;
        active: boolean;
        desktop: Image | null;
        mobile: Image | null;
    };
    subjectLabel: string | null;
    urls: { index: string; save: string; subjects: string };
    can: { manage: boolean };
}>();

const { locales, defaultLocale } = useStoreLocales();
const subjectTypes: Array<{ value: SubjectType; label: string }> = [
    { value: 'category', label: t('vani-store-contents::admin.banners_form.subject_category') },
    { value: 'brand', label: t('vani-store-contents::admin.banners_form.subject_brand') },
    { value: 'collection', label: t('vani-store-contents::admin.banners_form.subject_collection') },
];

const { form, save } = useAdminForm({
    desktop_media_id: props.banner?.desktop?.id ?? (null as number | null),
    mobile_media_id: props.banner?.mobile?.id ?? (null as number | null),
    subject_type: props.banner?.subject_type ?? 'category',
    subject_id: props.banner?.subject_id ?? (null as number | null),
    content: Object.fromEntries(locales.map((locale) => [locale.code, { title: '', markdown: '', button_text: '', ...(props.banner?.content[locale.code] ?? {}) }])) as Record<string, Texts>,
    button_url: props.banner?.button_url ?? '',
    active: props.banner?.active ?? true,
});
const errors = computed(() => form.errors as Record<string, string | undefined>);

const subjectId = computed({
    get: () => form.subject_id === null ? '' : String(form.subject_id),
    set: (value: string) => { form.subject_id = value === '' ? null : Number(value); },
});

// Đổi loại thì chọn lại đối tượng.
watch(() => form.subject_type, () => { form.subject_id = null; });

async function searchSubjects(term: string): Promise<Array<{ value: string; label: string }>> {
    const response = await getJson<{ data: Array<{ value: string; label: string }> }>(props.urls.subjects, { type: form.subject_type, q: term });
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
    if (props.banner && (await confirmAction({ title: t('vani-store-contents::admin.banners_form.delete_banner'), confirmLabel: t('vani-store-contents::admin.banners_form.delete'), tone: 'danger' })) !== false) {
        router.delete(`${props.urls.index}/${props.banner.id}`);
    }
}
</script>

<template>
    <Head :title="banner ? t('vani-store-contents::admin.banners_form.edit_banner') : t('vani-store-contents::admin.banners_form.add_banner')" />
    <PageHeader :title="banner ? (banner.content[defaultLocale]?.title || t('vani-store-contents::admin.banners_form.edit_banner')) : t('vani-store-contents::admin.banners_form.add_banner')">
        <Link :href="urls.index" :class="secondaryButton">{{ t('vani-store-contents::admin.banners_form.list') }}</Link>
    </PageHeader>

    <form class="grid gap-6 lg:grid-cols-[1fr_20rem]" @submit.prevent="submit">
        <div class="space-y-4">
            <section v-for="locale in locales" :key="locale.code" class="space-y-3 rounded-lg border border-slate-200 bg-white p-5">
                <h2 class="text-sm font-medium">{{ locale.label }}</h2>
                <FormField :label="t('vani-store-contents::admin.banners_form.title')" :error="errors[`content.${locale.code}.title`]">
                    <input v-model="form.content[locale.code].title" :class="inputClass" maxlength="160" :disabled="!can.manage" />
                </FormField>
                <FormField :label="t('vani-store-contents::admin.banners_form.short_text_markdown')" :error="errors[`content.${locale.code}.markdown`]">
                    <RichTextField :disabled="!can.manage" v-model="form.content[locale.code].markdown" :label="t('vani-store-contents::admin.banners_form.short_text_markdown')" :rows="3" />
                </FormField>
                <FormField :label="t('vani-store-contents::admin.banners_form.button_text')" :hint="t('vani-store-contents::admin.banners_form.empty_no_button')" :error="errors[`content.${locale.code}.button_text`]">
                    <input v-model="form.content[locale.code].button_text" :class="inputClass" maxlength="60" :disabled="!can.manage" />
                </FormField>
            </section>
        </div>

        <aside class="space-y-4">
            <section class="space-y-3 rounded-lg border border-slate-200 bg-white p-4">
                <FormField :label="t('vani-store-contents::admin.banners_form.subject_type')">
                    <Select v-model="form.subject_type" :options="subjectTypes" :disabled="!can.manage" />
                </FormField>
                <FormField :label="t('vani-store-contents::admin.banners_form.subject')" :error="errors.subject_id">
                    <Combobox v-model="subjectId" :search="searchSubjects" :selected-label="subjectLabel ?? undefined" :placeholder="t('vani-store-contents::admin.banners_form.choose_subject')" :aria-label="t('vani-store-contents::admin.banners_form.subject')" :disabled="!can.manage" />
                </FormField>
                <FormField :label="t('vani-store-contents::admin.banners_form.button_link')" :hint="t('vani-store-contents::admin.banners_form.store_path_https')" :error="errors.button_url">
                    <input v-model="form.button_url" :class="inputClass" maxlength="500" placeholder="/danh-muc/…" :disabled="!can.manage" />
                </FormField>
                <label class="flex items-center gap-2 text-sm"><input v-model="form.active" type="checkbox" :disabled="!can.manage" /> {{ t('vani-store-contents::admin.banners_form.active') }}</label>
                <div v-if="can.manage" class="flex gap-2">
                    <button type="submit" :class="primaryButton" :disabled="form.processing">{{ t('vani-store-contents::admin.banners_form.save') }}</button>
                    <button v-if="banner" type="button" :class="dangerButton" @click="destroy">{{ t('vani-store-contents::admin.banners_form.delete') }}</button>
                </div>
            </section>
            <section class="space-y-3 rounded-lg border border-slate-200 bg-white p-4">
                <h2 class="text-sm font-medium">{{ t('vani-store-contents::admin.banners_form.desktop_image') }}</h2>
                <p v-if="errors.desktop_media_id" class="text-sm text-red-600">{{ errors.desktop_media_id }}</p>
                <MediaField v-model="form.desktop_media_id" :label="t('vani-store-contents::admin.banners_form.desktop_image_2')" :disabled="!can.manage" />
                <p class="text-xs text-slate-500">{{ t('vani-store-contents::admin.banners_form.suggested_1600_480') }}</p>
            </section>
            <section class="space-y-3 rounded-lg border border-slate-200 bg-white p-4">
                <h2 class="text-sm font-medium">{{ t('vani-store-contents::admin.banners_form.mobile_image_optional') }}</h2>
                <MediaField v-model="form.mobile_media_id" :label="t('vani-store-contents::admin.banners_form.mobile_image')" :disabled="!can.manage" />
                <p class="text-xs text-slate-500">{{ t('vani-store-contents::admin.banners_form.not_chosen_use_desktop_image') }}</p>
            </section>
        </aside>
    </form>
</template>

