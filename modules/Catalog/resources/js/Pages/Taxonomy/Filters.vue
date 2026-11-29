<script setup lang="ts">
import { t } from '@admin/i18n';
import PageHeader from '@admin/Components/PageHeader.vue';
import Select from '@admin/Components/Select.vue';
import Sortable from '@admin/Components/Sortable.vue';
import SortHandle from '@admin/Components/SortHandle.vue';
import { primaryButton } from '@admin/styles';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import CatalogTabs from '../../Components/CatalogTabs.vue';
import type { NavItem } from '../../types';

interface Facet {
    key: string;
    type: 'brand' | 'price' | 'option' | 'attribute';
    label: string;
    displays: string[];
    enabled: boolean;
    display: string;
}

/**
 * Bộ lọc của trang danh sách (§3.5-1): bật/tắt, thứ tự (kéo-thả), kiểu hiển thị. Tuỳ chọn biến thể lấy từ loại đánh dấu "lọc được"
 * (ADR-045), thuộc tính lấy từ "dùng để lọc".
 */
const props = defineProps<{ nav: NavItem[]; facets: Facet[]; displayLabels: Record<string, string>; canManage: boolean }>();

const form = useForm<{ facets: Facet[] }>({ facets: props.facets.map((facet) => ({ ...facet })) });
const errors = computed(() => form.errors as Record<string, string | undefined>);
const baseUrl = computed(() => props.nav.find((item) => item.key === 'filters')?.url ?? '');
const displayOptions = (facet: Facet) => facet.displays.map((value) => ({ value, label: props.displayLabels[value] ?? value }));
const kindLabel: Record<Facet['type'], string> = { brand: t('catalog::admin.taxonomy_filters.brand'), price: t('catalog::admin.taxonomy_filters.list_price'), option: t('catalog::admin.taxonomy_filters.variant_options_skus_sale'), attribute: t('catalog::admin.taxonomy_filters.attributes') };

function save(): void {
    form.transform((data) => ({ facets: data.facets.map(({ key, enabled, display }) => ({ key, enabled, display })) })).put(baseUrl.value, { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('catalog::admin.taxonomy_filters.filters')" />
    <CatalogTabs :nav="nav" active="filters" />
    <PageHeader :title="t('catalog::admin.taxonomy_filters.filters')" :subtitle="t('catalog::admin.taxonomy_filters.filters_category_brand_search_pages')">
        <template v-if="canManage" #save>
            <button type="button" :class="primaryButton" :disabled="form.processing" @click="save">{{ t('catalog::admin.taxonomy_filters.save') }}</button>
        </template>
    </PageHeader>

    <p class="mb-4 text-sm text-slate-500">{{ t('catalog::admin.taxonomy_filters.add_attribute_filters_turn_use') }}</p>

    <Sortable v-model="form.facets" v-slot="{ item: facet, index, handle }" tag="ol" item-tag="li" item-class="flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 bg-white p-3" :item-key="(facet) => facet.key" :item-label="(facet) => facet.label" :disabled="!canManage">
            <SortHandle v-if="canManage" v-bind="handle" />
            <label class="flex min-w-48 flex-1 items-center gap-2 text-sm" :data-facet="facet.key">
                <input v-model="facet.enabled" type="checkbox" :disabled="!canManage" />
                <span class="font-medium">{{ facet.label }}</span>
                <span class="text-xs text-slate-500">{{ kindLabel[facet.type] }}</span>
            </label>
            <div class="w-40">
                <Select v-model="facet.display" :options="displayOptions(facet)" :disabled="!canManage || facet.displays.length < 2" :aria-label="t('catalog::admin.taxonomy_filters.display_style')" />
            </div>
            <p v-if="errors[`facets.${index}.key`] || errors[`facets.${index}.display`]" class="w-full text-sm text-red-600">{{ errors[`facets.${index}.key`] ?? errors[`facets.${index}.display`] }}</p>
    </Sortable>
</template>
