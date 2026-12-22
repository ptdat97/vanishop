<script setup lang="ts">
import { t } from '@admin/i18n';
import FormField from '@admin/Components/FormField.vue';
import MediaField from '@admin/Components/Media/MediaField.vue';
import Sortable from '@admin/Components/Sortable.vue';
import SortHandle from '@admin/Components/SortHandle.vue';
import { useStoreLocales } from '@admin/locales';
import { inputClass, secondaryButton } from '@admin/styles';
import { inject } from 'vue';
import { type MenuBanner, menuEditorKey, newMenuBanner } from '../menu';
import LinkPicker from './LinkPicker.vue';

/** Banner ảnh của một mục mega-menu: ảnh, link, chữ dưới ảnh; kéo-thả để đổi thứ tự. */
const props = defineProps<{
    itemId: string;
    errors: Record<string, string | undefined>;
    /** Tiền tố khoá lỗi, vd. `items.0.banners` → `items.0.banners.1.image_media_id`. */
    path: string;
}>();
const banners = defineModel<MenuBanner[]>({ default: () => [] });

const context = inject(menuEditorKey)!;
const { locales } = useStoreLocales();
const name = (banner: MenuBanner): string => t('storefront::admin.menu_items.banner_number', { number: banners.value.indexOf(banner) + 1 });
</script>

<template>
    <div class="space-y-3 rounded-md border border-slate-200 bg-slate-50 p-3" data-menu-banners>
        <div>
            <p class="font-medium text-slate-700">{{ t('storefront::admin.menu_items.banners') }}</p>
            <p class="text-xs text-slate-500">{{ t('storefront::admin.menu_items.banners_hint', { max: context.maxBanners }) }}</p>
            <p v-if="props.errors[path]" class="text-xs text-red-600">{{ props.errors[path] }}</p>
        </div>
        <Sortable v-model="banners" v-slot="{ item: banner, index, handle }" :item-key="(item) => item.id" :item-label="name">
            <div class="rounded-md border border-slate-200 bg-white p-3">
                <div class="mb-3 flex items-center gap-2">
                    <SortHandle v-bind="handle" />
                    <span class="flex-1 font-medium">{{ name(banner) }}</span>
                    <button type="button" class="px-2 text-red-600 hover:underline" @click="banners = banners.filter((candidate) => candidate !== banner)">{{ t('storefront::admin.menu_items.delete') }}</button>
                </div>
                <div class="grid gap-3 md:grid-cols-2">
                    <div>
                        <MediaField v-model="banner.image_media_id" :label="t('storefront::admin.menu_items.banner_image')" />
                        <p v-if="props.errors[`${path}.${index}.image_media_id`]" class="mt-1 text-xs text-red-600">{{ props.errors[`${path}.${index}.image_media_id`] }}</p>
                    </div>
                    <div class="space-y-3">
                        <div class="space-y-2">
                            <span class="block font-medium text-slate-700">Link</span>
                            <LinkPicker v-model="banner.link" :item-id="`${itemId}.${banner.id}`" :empty-label="t('storefront::admin.menu_items.banner_no_link')" />
                            <p v-if="props.errors[`${path}.${index}.link`]" class="text-xs text-red-600">{{ props.errors[`${path}.${index}.link`] }}</p>
                        </div>
                        <FormField v-for="option in locales" :key="option.code" :label="t('storefront::admin.menu_items.banner_caption', { label: option.label })" :hint="t('storefront::admin.menu_items.banner_caption_hint')">
                            <input v-model="banner.label[option.code]" :class="inputClass" maxlength="80" />
                        </FormField>
                    </div>
                </div>
            </div>
        </Sortable>
        <button v-if="banners.length < context.maxBanners" type="button" :class="secondaryButton" @click="banners = [...banners, newMenuBanner()]">{{ t('storefront::admin.menu_items.add_banner') }}</button>
    </div>
</template>
