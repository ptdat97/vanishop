<script setup lang="ts">
import { t } from '@admin/i18n';
import PageHeader from '@admin/Components/PageHeader.vue';
import FormField from '@admin/Components/FormField.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { confirmAction } from '@admin/confirm';
import { useDateTime } from '@admin/datetime';
import { useStoreLocales } from '@admin/locales';
import { dangerButton, inputClass, primaryButton, secondaryButton } from '@admin/styles';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, provide, reactive, ref } from 'vue';
import ClearPageCacheButton from '../../Components/ClearPageCacheButton.vue';
import MenuItems from '../../Components/MenuItems.vue';
import { type LinkTypeOption, type MenuItem, menuEditorKey, newMenuItem } from '../../menu';

const props = defineProps<{
    baseUrl: string;
    searchUrl: string;
    locations: Array<{ code: string; label: string; depth: number; image_depth: number; mega: boolean; banners: number }>;
    location: string | null;
    menu: null | { items: MenuItem[]; title: Record<string, string> | null; published_at: string | null; has_changes: boolean; versions: Array<{ published_at: string | null; count: number }> };
    maxBanners: number;
    linkTypes: LinkTypeOption[];
    linkLabels: Record<string, { label: string; exists: boolean }>;
    images: Record<number, string>;
}>();

const formatDate = useDateTime();
const { locales } = useStoreLocales();
const current = computed(() => props.locations.find((item) => item.code === props.location) ?? null);
// Cây menu đệ quy: giữ bằng ref (kiểu của useForm không nhận kiểu đệ quy), gửi bằng router.
// Props của Inertia là Proxy phản ứng — structuredClone không chép được Proxy (DataCloneError); cây menu là JSON thuần.
const cloneItems = (): MenuItem[] => JSON.parse(JSON.stringify(props.menu?.items ?? [])) as MenuItem[];
const items = ref<MenuItem[]>(cloneItems());
const title = ref({ ...props.menu?.title });
const draft = () => ({ items: items.value, ...(props.menu?.title != null ? { title: title.value } : {}) });
const saved = ref(JSON.stringify(draft()));
const dirty = computed(() => JSON.stringify(draft()) !== saved.value);
const processing = ref(false);
const errors = computed(() => usePage().props.errors as Record<string, string | undefined>);
const locationUrl = (action = ''): string => `${props.baseUrl}/${props.location}${action}`;

provide(menuEditorKey, reactive({ maxBanners: props.maxBanners, linkTypes: props.linkTypes, searchUrl: props.searchUrl, linkLabels: { ...props.linkLabels }, images: { ...props.images } }));

function reload(): void {
    items.value = cloneItems();
    title.value = { ...props.menu?.title };
    saved.value = JSON.stringify(draft());
}

function add(): void {
    items.value.push(newMenuItem());
}

function save(onSuccess?: () => void): void {
    router.put(locationUrl(), draft() as never, {
        preserveScroll: true,
        onStart: () => (processing.value = true),
        onFinish: () => (processing.value = false),
        onSuccess: () => {
            reload();
            onSuccess?.();
        },
    });
}

async function publish(): Promise<void> {
    if (dirty.value && (await confirmAction({ title: t('storefront::admin.design_menus.unsaved_changes'), message: t('storefront::admin.design_menus.save_draft_publish'), confirmLabel: t('storefront::admin.design_menus.save_publish') })) === false) {
        return;
    }
    const send = (): void => router.post(locationUrl('/publish'), {}, { preserveScroll: true, onSuccess: reload });
    if (dirty.value) {
        save(send);
    } else {
        send();
    }
}

async function discard(): Promise<void> {
    if ((await confirmAction({ title: t('storefront::admin.design_menus.discard_unpublished_changes'), message: t('storefront::admin.design_menus.draft_goes_back_version_shown'), confirmLabel: t('storefront::admin.design_menus.discard_changes'), tone: 'danger' })) !== false) {
        router.post(locationUrl('/discard'), {}, { preserveScroll: true, onSuccess: reload });
    }
}

async function restore(version: number): Promise<void> {
    if ((await confirmAction({ title: t('storefront::admin.design_menus.restore_version_into_draft'), message: t('storefront::admin.design_menus.current_draft_replaced_store_changes'), confirmLabel: t('storefront::admin.design_menus.restore') })) !== false) {
        router.post(locationUrl(`/restore/${version}`), {}, { preserveScroll: true, onSuccess: reload });
    }
}
</script>

<template>
    <Head title="Menu" />
    <PageHeader title="Menu" :subtitle="t('storefront::admin.design_menus.menus_locations_theme_declares_save')">
        <template v-if="location">
            <button v-if="menu?.has_changes && menu.published_at" type="button" :class="dangerButton" @click="discard">{{ t('storefront::admin.design_menus.discard_changes') }}</button>
            <button type="button" :class="secondaryButton" :disabled="processing" @click="save()">{{ t('storefront::admin.design_menus.save_draft') }}</button>
            <button type="button" :class="primaryButton" :disabled="processing" @click="publish">{{ t('storefront::admin.design_menus.publish') }}</button>
        </template>
        <ClearPageCacheButton />
    </PageHeader>

    <p v-if="!locations.length" class="rounded-lg border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">{{ t('storefront::admin.design_menus.current_theme_declares_no_menu') }}</p>

    <div v-else class="grid gap-6 lg:grid-cols-[14rem_1fr]">
        <nav class="space-y-1 text-sm" :aria-label="t('storefront::admin.design_menus.menu_location')">
            <Link
                v-for="item in locations"
                :key="item.code"
                :href="`${baseUrl}?location=${item.code}`"
                class="block rounded-md px-3 py-2"
                :class="item.code === location ? 'bg-indigo-50 font-medium text-indigo-700' : 'text-slate-600 hover:bg-slate-100'"
            >
                {{ item.label }}
                <span class="block font-mono text-xs text-slate-400">{{ t('storefront::admin.design_menus.code_depth_levels', { code: item.code, depth: item.depth }) }}</span>
            </Link>
        </nav>

        <section v-if="current && menu" class="space-y-4">
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <StatusBadge v-if="!menu.published_at" :label="t('storefront::admin.design_menus.not_published_store_uses_theme')" tone="warning" class="max-w-full whitespace-normal!" />
                <template v-else>
                    <StatusBadge :label="t('storefront::admin.design_menus.published')" tone="success" />
                    <span class="text-slate-500">{{ formatDate(menu.published_at) }}</span>
                    <StatusBadge v-if="menu.has_changes || dirty" :label="t('storefront::admin.design_menus.has_unpublished_changes')" tone="warning" class="max-w-full whitespace-normal!" />
                </template>
            </div>
            <p v-if="errors.items" class="text-sm text-red-600">{{ errors.items }}</p>

            <div v-if="menu.title !== null" class="grid gap-4 rounded-lg border border-slate-200 bg-white p-4 md:grid-cols-2">
                <FormField
                    v-for="option in locales"
                    :key="option.code"
                    :label="t('storefront::admin.design_menus.footer_title', { locale: option.label })"
                    :error="errors[`title.${option.code}`]"
                >
                    <input v-model="title[option.code]" :class="inputClass" maxlength="120" />
                </FormField>
            </div>

            <MenuItems v-model:items="items" :max-depth="current.depth" :image-depth="current.image_depth" :mega="current.mega" :max-banners="current.banners" :errors="errors" path="items" />
            <p v-if="!items.length" class="rounded-lg border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">{{ t('storefront::admin.design_menus.no_items_yet') }}</p>
            <button type="button" :class="secondaryButton" @click="add">{{ t('storefront::admin.design_menus.add_item') }}</button>

            <div v-if="menu.versions.length" class="rounded-lg border border-slate-200 bg-white p-4 text-sm">
                <h2 class="mb-2 font-semibold">{{ t('storefront::admin.design_menus.previously_published_versions') }}</h2>
                <ul class="divide-y divide-slate-100">
                    <li v-for="(version, index) in menu.versions" :key="index" class="flex items-center justify-between py-1.5">
                        <span>{{ t('storefront::admin.design_menus.published_count_items', { published_at: formatDate(version.published_at), count: version.count }) }}</span>
                        <button type="button" class="text-indigo-600 hover:underline" @click="restore(index)">{{ t('storefront::admin.design_menus.restore_into_draft') }}</button>
                    </li>
                </ul>
            </div>
        </section>
    </div>
</template>
