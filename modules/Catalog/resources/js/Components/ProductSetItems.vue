<script setup lang="ts">
import { t } from '@admin/i18n';
import Combobox from '@admin/Components/Combobox.vue';
import DataTable from '@admin/Components/DataTable.vue';
import Select from '@admin/Components/Select.vue';
import { getJson } from '@admin/http';
import { fillPicks, type SetVariant } from '@admin/setMatching';
import { inputClass, primaryButton, secondaryButton } from '@admin/styles';
import { router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import type { ProductSet, SetCandidate, SetItem } from '../types';

/**
 * Thẻ "Set gồm các món" (ADR-059): mỗi SKU của set chọn một SKU của từng món. Thêm món thì SKU cùng cỡ/màu được điền sẵn; lưu riêng,
 * không theo nút Lưu của form sản phẩm.
 */
const props = defineProps<{ productUrl: string; set: ProductSet; canManagePrices: boolean }>();

const page = usePage<{ errors: Record<string, string> }>();
const error = computed(() => {
    const errors = page.props.errors ?? {};
    return errors.components ?? Object.entries(errors).find(([key]) => key === 'discount_percent' || key.startsWith('items.'))?.[1];
});

const items = ref<SetItem[]>([]);
const automaticPrice = ref(false);
const discount = ref(0);
const saving = ref(false);
const search = ref('');
const found = new Map<string, SetCandidate>();

const payload = computed(() => ({
    items: items.value.map((item) => ({ quantity: item.quantity, picks: item.picks })),
    discount_percent: automaticPrice.value && items.value.length > 0 ? discount.value : null,
}));
const saved = ref('');
const dirty = computed(() => JSON.stringify(payload.value) !== saved.value);

function reset(): void {
    items.value = props.set.items.map((item) => ({ ...item, picks: fillEmpty(item.picks) }));
    automaticPrice.value = props.set.discount_percent !== null;
    discount.value = props.set.discount_percent ?? 0;
    saved.value = JSON.stringify(payload.value);
}
/** SKU thêm sau khi tạo set chưa có món: hiện ô trống để nhân viên chọn. */
const fillEmpty = (picks: SetItem['picks']): SetItem['picks'] => Object.fromEntries(props.set.rows.map((row) => [row.id, picks[row.id] ?? null]));
watch(() => JSON.stringify(props.set), reset, { immediate: true });

async function searchProducts(term: string): Promise<Array<{ value: string; label: string }>> {
    const { data } = await getJson<{ data: SetCandidate[] }>(`${props.productUrl}/set/candidates`, { q: term });
    return data.map((candidate) => {
        found.set(String(candidate.product_id), candidate);
        return { value: String(candidate.product_id), label: `${candidate.name} · ${candidate.code}` };
    });
}

function add(option: { value: string }): void {
    const candidate = found.get(option.value);
    if (candidate) items.value.push({ ...candidate, quantity: 1, picks: fillPicks(props.set.rows, candidate.variants, {}) });
    // Combobox ghi giá trị vừa chọn trong cùng lượt: đợi lượt sau mới xoá được chữ trong ô.
    void nextTick(() => (search.value = ''));
}

function pick(item: SetItem, rowId: number, variantId: number | null): void {
    item.picks[rowId] = variantId;
    const example = item.variants.find((variant) => variant.id === variantId);
    if (example) item.picks = fillPicks(props.set.rows, item.variants, item.picks, example);
}

const options = (item: SetItem): Array<{ value: number; label: string }> =>
    item.variants.map((variant) => ({ value: variant.id, label: [variant.label || variant.sku, variant.active ? '' : t('catalog::admin.product_set.inactive')].filter(Boolean).join(' ') }));
const columns = computed(() => [
    { key: 'set', label: t('catalog::admin.product_set.set_sku') },
    ...items.value.map((item, index) => ({ key: `item-${index}`, label: item.name, class: 'min-w-44' })),
]);
const rowLabel = (row: SetVariant): string => row.label || row.sku;

function save(): void {
    router.put(`${props.productUrl}/set`, payload.value, { preserveScroll: true, onStart: () => (saving.value = true), onFinish: () => (saving.value = false) });
}
</script>

<template>
    <section class="space-y-4 rounded-lg border border-slate-200 bg-white p-5" aria-labelledby="product-set-title" data-product-set>
        <div>
            <h2 id="product-set-title" class="text-sm font-medium">
                {{ t('catalog::admin.product_set.title') }}
                <span v-if="dirty" class="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-normal text-amber-800">{{ t('catalog::admin.products_form.unsaved') }}</span>
            </h2>
            <p class="mt-1 text-sm text-slate-600">{{ t('catalog::admin.product_set.help') }}</p>
        </div>

        <p v-if="!set.rows.length" class="text-sm text-slate-500">{{ t('catalog::admin.product_set.need_sku') }}</p>
        <template v-else>
            <div class="max-w-md">
                <Combobox v-model="search" :search="searchProducts" :placeholder="t('catalog::admin.product_set.add_item')" :aria-label="t('catalog::admin.product_set.add_item')" :empty-text="t('catalog::admin.product_set.nothing_found')" data-set-add @select="add" />
            </div>

            <template v-if="items.length">
                <ul class="divide-y divide-slate-100 rounded-md border border-slate-200 text-sm">
                    <li v-for="(item, index) in items" :key="index" class="flex flex-wrap items-center gap-3 px-3 py-2">
                        <span class="min-w-0 flex-1"><span class="block font-medium text-slate-900">{{ item.name }}</span><span class="font-mono text-xs text-slate-500">{{ item.code }}</span></span>
                        <label class="flex items-center gap-2 text-xs text-slate-600">
                            {{ t('catalog::admin.product_set.quantity') }}
                            <input v-model.number="item.quantity" type="number" min="1" max="99" :class="inputClass" class="!w-20 !py-1" data-set-quantity />
                        </label>
                        <button type="button" class="text-red-600 hover:underline" @click="items.splice(index, 1)">{{ t('catalog::admin.product_set.remove') }}</button>
                    </li>
                </ul>
                <DataTable :columns="columns" :rows="set.rows" :table-id="false" :row-class="(row) => (row.active ? undefined : 'text-slate-400')">
                    <template #cell-set="{ row }">
                        <span class="block">{{ rowLabel(row) }}</span>
                        <span v-if="row.label" class="font-mono text-xs text-slate-500">{{ row.sku }}</span>
                    </template>
                    <template v-for="(item, index) in items" :key="index" #[`cell-item-${index}`]="{ row }">
                        <Select
                            :model-value="item.picks[row.id] ?? null"
                            :options="options(item)"
                            :empty-label="t('catalog::admin.product_set.choose_sku')"
                            :empty-value="null"
                            :aria-label="t('catalog::admin.product_set.sku_for', { item: item.name, set: rowLabel(row) })"
                            @update:model-value="(value: number | null) => pick(item, row.id, value)"
                        />
                    </template>
                </DataTable>
            </template>

            <fieldset v-if="items.length" class="space-y-2" :disabled="!canManagePrices">
                <label class="flex items-start gap-2 text-sm">
                    <input v-model="automaticPrice" type="checkbox" class="mt-0.5" data-set-automatic-price />
                    <span>
                        <span class="font-medium text-slate-700">{{ t('catalog::admin.product_set.automatic_price') }}</span>
                        <span class="block text-xs text-slate-500">{{ t('catalog::admin.product_set.automatic_price_help') }}</span>
                    </span>
                </label>
                <label v-if="automaticPrice" class="flex items-center gap-2 pl-6 text-sm text-slate-700">
                    {{ t('catalog::admin.product_set.discount_percent') }}
                    <input v-model.number="discount" type="number" min="0" max="99" :class="inputClass" class="!w-24" data-set-discount />
                </label>
            </fieldset>

            <p v-if="error" role="alert" class="text-sm text-red-600">{{ error }}</p>
            <div v-if="dirty" class="flex gap-2">
                <button type="button" :class="primaryButton" :disabled="saving" data-set-save @click="save">{{ t('catalog::admin.product_set.save') }}</button>
                <button type="button" :class="secondaryButton" :disabled="saving" @click="reset">{{ t('catalog::admin.product_set.undo') }}</button>
            </div>
        </template>
    </section>
</template>
