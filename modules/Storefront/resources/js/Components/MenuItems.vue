<script setup lang="ts">
import { t } from '@admin/i18n';
import DateInput from '@admin/Components/DateInput.vue';
import FormField from '@admin/Components/FormField.vue';
import MediaField from '@admin/Components/Media/MediaField.vue';
import MediaPicker from '@admin/Components/Media/MediaPicker.vue';
import Select from '@admin/Components/Select.vue';
import Sortable from '@admin/Components/Sortable.vue';
import SortHandle from '@admin/Components/SortHandle.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { confirmAction } from '@admin/confirm';
import { useStoreLocales } from '@admin/locales';
import { inputClass, secondaryButton } from '@admin/styles';
import type { MediaItem } from '@admin/types';
import { inject, ref } from 'vue';
import { type MenuItem, menuEditorKey, newMenuItem } from '../menu';
import LinkPicker from './LinkPicker.vue';
import MenuBanners from './MenuBanners.vue';

/**
 * Cây menu của trình sửa. Sắp xếp bằng kéo-thả dùng chung (`Sortable`, dạng cây): kéo tay nắm để đổi chỗ, kéo lệch phải
 * để thành mục con, lệch trái để ra cấp ngoài; bàn phím trên tay nắm: ↑ ↓ đổi chỗ, → thụt vào mục trên, ← thụt ra.
 */
const props = defineProps<{
    maxDepth: number;
    /** Mục tới cấp này được gắn ảnh (theme.json `menus.<vị trí>.image_depth`, mặc định 1). */
    imageDepth?: number;
    /** Mục cấp 1 được chọn kiểu mega-menu (theme.json `menus.<vị trí>.mega`). */
    mega?: boolean;
    /** Số banner tối đa của mỗi mục cấp 1 không cần mega-menu (theme.json `menus.<vị trí>.banners`, 0 = không có). */
    maxBanners?: number;
    errors: Record<string, string | undefined>;
    /** Tiền tố khoá lỗi validate của cây, vd. `items` → `items.0.children.1.link`. */
    path: string;
}>();
const items = defineModel<MenuItem[]>('items', { required: true });

const context = inject(menuEditorKey)!;
const { locales } = useStoreLocales();
const opened = ref<string | null>(null);
const picking = ref<MenuItem | null>(null);
const badgeOptions = [
    { value: 'new' as const, label: t('storefront::admin.menu_items.new') },
    { value: 'sale' as const, label: t('storefront::admin.menu_items.sale') },
];
const displayOptions = [
    { value: 'dropdown' as const, label: t('storefront::admin.menu_items.display_dropdown') },
    { value: 'mega' as const, label: t('storefront::admin.menu_items.display_mega') },
];

function title(item: MenuItem): string {
    const override = Object.values(item.label).find((text) => text);
    return override || context.linkLabels[item.id]?.label || (item.link ? `${item.link.type}: ${item.link.value || '…'}` : t('storefront::admin.menu_items.unnamed'));
}

async function remove(siblings: MenuItem[], index: number): Promise<void> {
    const item = siblings[index];
    const message = item.children.length ? t('storefront::admin.menu_items.count_sub_items_deleted_too', { count: item.children.length }) : undefined;
    if ((await confirmAction({ title: t('storefront::admin.menu_items.delete_item_title', { title: title(item) }), message, confirmLabel: t('storefront::admin.menu_items.delete'), tone: 'danger' })) !== false) {
        // Cấp gốc là mảng của v-model: phát mảng mới; cấp con sửa tại chỗ.
        if (siblings === items.value) items.value = items.value.filter((candidate) => candidate !== item);
        else siblings.splice(index, 1);
    }
}

function addChild(item: MenuItem): void {
    const child = newMenuItem();
    item.children.push(child);
    opened.value = child.id;
}

function setDisplay(item: MenuItem, display: MenuItem['display']): void {
    item.display = display;
    item.banners ??= [];
}

/** Ô chữ huy hiệu theo ngôn ngữ; mục lưu trước khi có ô này chưa có `badge_label`. */
function setBadgeLabel(item: MenuItem, locale: string, text: string): void {
    item.badge_label = { ...item.badge_label, [locale]: text };
}

function badgeText(item: MenuItem): string {
    return Object.values(item.badge_label ?? {}).find((text) => text) ?? (item.badge === 'new' ? t('storefront::admin.menu_items.new') : t('storefront::admin.menu_items.sale'));
}

function pickImage(items: MediaItem[]): void {
    if (picking.value && items[0]) {
        picking.value.image_media_id = items[0].id;
        context.images[items[0].id] = items[0].thumb_url ?? items[0].url;
    }
    picking.value = null;
}

const fieldError = (path: number[], field: string): string | undefined => props.errors[`${props.path}.${path.join('.children.')}.${field}`];
</script>

<template>
    <div>
    <Sortable
        v-model="items"
        v-slot="{ item, index, depth: level, path: itemPath, siblings, handle }"
        children-key="children"
        :max-depth="maxDepth"
        tag="ol"
        item-tag="li"
        :item-key="(item) => item.id"
        :item-label="title"
    >
        <div class="rounded-md border border-slate-200 bg-white" :data-menu-item="item.id">
            <div class="flex flex-wrap items-center gap-2 px-3 py-2 text-sm">
                <SortHandle v-bind="handle" />
                <button type="button" class="flex-1 text-left font-medium" :aria-expanded="opened === item.id" @click="opened = opened === item.id ? null : item.id">
                    {{ title(item) }}
                    <span v-if="item.children.length" class="ml-1 text-xs text-slate-400">{{ t('storefront::admin.menu_items.count_sub_items', { count: item.children.length }) }}</span>
                </button>
                <StatusBadge v-if="!item.enabled" :label="t('storefront::admin.menu_items.off')" />
                <StatusBadge v-if="item.badge" :label="badgeText(item)" :tone="item.badge === 'new' ? 'success' : 'danger'" />
                <StatusBadge v-if="context.linkLabels[item.id]?.exists === false" :label="t('storefront::admin.menu_items.broken_link')" tone="danger" />
                <button type="button" class="px-2 text-red-600 hover:underline" @click="remove(siblings, index)">{{ t('storefront::admin.menu_items.delete') }}</button>
            </div>

            <div v-if="opened === item.id" class="grid gap-3 border-t border-slate-100 p-3 text-sm md:grid-cols-2">
                <div class="space-y-2">
                    <span class="block font-medium text-slate-700">Link</span>
                    <LinkPicker v-model="item.link" :item-id="item.id" />
                    <p v-if="fieldError(itemPath, 'link')" class="text-xs text-red-600">{{ fieldError(itemPath, 'link') }}</p>
                </div>
                <div class="space-y-2">
                    <label v-for="option in locales" :key="option.code" class="block">
                        <span class="mb-1 block text-slate-700">{{ t('storefront::admin.menu_items.label_label', { label: option.label }) }}</span>
                        <input v-model="item.label[option.code]" :class="inputClass" maxlength="80" :placeholder="context.linkLabels[item.id]?.label ?? t('storefront::admin.menu_items.leave_empty_target_s_name')" />
                    </label>
                    <p v-if="fieldError(itemPath, 'label')" class="text-xs text-red-600">{{ fieldError(itemPath, 'label') }}</p>
                </div>
                <label class="block">
                    <span class="mb-1 block text-slate-700">{{ t('storefront::admin.menu_items.badge') }}</span>
                    <Select v-model="item.badge" :options="badgeOptions" :empty-label="t('storefront::admin.menu_items.no')" :empty-value="null" />
                </label>
                <label class="flex items-center gap-2 self-end"><input v-model="item.enabled" type="checkbox" /> {{ t('storefront::admin.menu_items.display') }}</label>
                <div v-if="item.badge" class="grid gap-3 md:col-span-2 md:grid-cols-2">
                    <FormField v-for="option in locales" :key="option.code" :label="t('storefront::admin.menu_items.badge_label', { label: option.label })" :hint="t('storefront::admin.menu_items.badge_label_hint')">
                        <input :value="item.badge_label?.[option.code] ?? ''" :class="inputClass" maxlength="12" @input="setBadgeLabel(item, option.code, ($event.target as HTMLInputElement).value)" />
                    </FormField>
                </div>
                <label class="block">
                    <span class="mb-1 block text-slate-700">{{ t('storefront::admin.menu_items.show_from_store_time') }}</span>
                    <DateInput v-model="item.visible_from" with-time />
                </label>
                <label class="block">
                    <span class="mb-1 block text-slate-700">{{ t('storefront::admin.menu_items.hide_from') }}</span>
                    <DateInput v-model="item.visible_to" with-time />
                    <span v-if="fieldError(itemPath, 'visible_to')" class="text-xs text-red-600">{{ fieldError(itemPath, 'visible_to') }}</span>
                </label>
                <!-- Vị trí có banner thì cấp 1 dùng banner; ô ảnh chỉ còn để gỡ ảnh đã gắn từ trước. -->
                <div v-if="level <= (imageDepth ?? 1) && (level > 1 || !maxBanners || item.image_media_id)" class="flex items-center gap-3 md:col-span-2">
                    <img v-if="item.image_media_id && context.images[item.image_media_id]" :src="context.images[item.image_media_id]" alt="" class="h-12 w-12 rounded object-cover" />
                    <button type="button" :class="secondaryButton" @click="picking = item">{{ item.image_media_id ? t('storefront::admin.menu_items.change_image') : level === 1 ? t('storefront::admin.menu_items.image_mega_menu_banner') : t('storefront::admin.menu_items.image_category_tile') }}</button>
                    <button v-if="item.image_media_id" type="button" class="text-red-600 hover:underline" @click="item.image_media_id = null; item.image_mobile_media_id = null">{{ t('storefront::admin.menu_items.remove_image') }}</button>
                    <MediaField v-if="item.image_media_id" :model-value="item.image_mobile_media_id ?? null"
                        :label="t('storefront::admin.responsive_images.mobile')" @update:model-value="item.image_mobile_media_id = typeof $event === 'number' ? $event : null" />
                    <p v-if="fieldError(itemPath, 'image_mobile_media_id')" class="text-sm text-red-600">{{ fieldError(itemPath, 'image_mobile_media_id') }}</p>
                </div>
                <div v-if="mega && level === 1" class="space-y-3 md:col-span-2">
                    <FormField :label="t('storefront::admin.menu_items.display_style')" :hint="t('storefront::admin.menu_items.display_mega_hint')" :error="fieldError(itemPath, 'display')">
                        <Select :model-value="item.display ?? 'dropdown'" :options="displayOptions" @update:model-value="setDisplay(item, $event as MenuItem['display'])" />
                    </FormField>
                    <MenuBanners v-if="item.display === 'mega'" v-model="item.banners" :item-id="item.id" :max="context.maxBanners" :hint="t('storefront::admin.menu_items.banners_hint', { max: context.maxBanners })" :errors="errors" :path="`${path}.${itemPath.join('.children.')}.banners`" />
                </div>
                <MenuBanners v-if="maxBanners && level === 1 && item.display !== 'mega'" v-model="item.banners" class="md:col-span-2" :item-id="item.id" :max="maxBanners" :hint="t('storefront::admin.menu_items.banners_mobile_hint', { max: maxBanners })" :errors="errors" :path="`${path}.${itemPath.join('.children.')}.banners`" />
                <div v-if="level < maxDepth" class="md:col-span-2">
                    <button type="button" :class="secondaryButton" @click="addChild(item)">{{ t('storefront::admin.menu_items.sub_item') }}</button>
                </div>
            </div>
        </div>
    </Sortable>
    <MediaPicker :open="picking !== null" :title="t('storefront::admin.menu_items.image_menu_item')" :multiple="false" @update:open="(value) => !value && (picking = null)" @select="pickImage" />
    </div>
</template>
