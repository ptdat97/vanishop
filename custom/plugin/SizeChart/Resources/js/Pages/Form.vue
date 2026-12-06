<script setup lang="ts">
import RichTextField from '@admin/Components/RichTextField.vue';
import { t } from '@admin/i18n';
import { useAdminForm } from '@admin/forms';
import Sortable from '@admin/Components/Sortable.vue';
import SortHandle from '@admin/Components/SortHandle.vue';
import FormField from '@admin/Components/FormField.vue';
import MediaPicker from '@admin/Components/Media/MediaPicker.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Select from '@admin/Components/Select.vue';
import { confirmAction } from '@admin/confirm';
import { useStoreLocales } from '@admin/locales';
import { dangerButton, inputClass, primaryButton, secondaryButton } from '@admin/styles';
import type { MediaItem } from '@admin/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Block =
    | { type: 'image'; media_id: number; alt: string; url?: string | null }
    | { type: 'text'; markdown: string }
    | { type: 'table'; rows: string[][] };

interface Rule {
    size: string;
    height_min: number | null;
    height_max: number | null;
    weight_min: number | null;
    weight_max: number | null;
    note: string;
}

const props = defineProps<{
    chart: null | {
        id: number;
        names: Record<string, string>;
        base_unit: string;
        display_unit: string | null;
        blocks: Block[];
        advisor_enabled: boolean;
        advisor_rules: Rule[];
        is_default: boolean;
        active: boolean;
        lock_version: number;
    };
    units: string[];
    can: { manage: boolean };
    urls: { base: string };
}>();

const { locales, defaultLocale } = useStoreLocales();
const { form, save } = useAdminForm({
    names: Object.fromEntries(locales.map(({ code }) => [code, props.chart?.names[code] ?? ''])) as Record<string, string>,
    base_unit: props.chart?.base_unit ?? 'cm',
    display_unit: props.chart?.display_unit ?? (null as string | null),
    blocks: (props.chart?.blocks ?? [{ type: 'table', rows: [['Size', t('vani-size-chart::admin.form.bust'), 'Eo', t('vani-size-chart::admin.form.hips')], ['S', '', '', ''], ['M', '', '', '']] }]) as Block[],
    advisor_enabled: props.chart?.advisor_enabled ?? false,
    advisor_rules: (props.chart?.advisor_rules ?? []) as Rule[],
    is_default: props.chart?.is_default ?? false,
    active: props.chart?.active ?? true,
    lock_version: props.chart?.lock_version ?? null,
}, { lockVersion: () => props.chart?.lock_version });
const errors = computed(() => form.errors as Record<string, string | undefined>);
const picking = ref(false);

function addBlock(type: Block['type']): void {
    if (type === 'image') {
        picking.value = true;
    } else if (type === 'text') {
        form.blocks.push({ type: 'text', markdown: '' });
    } else {
        form.blocks.push({ type: 'table', rows: [['Size', ''], ['S', '']] });
    }
}

function onPicked(items: MediaItem[]): void {
    for (const item of items) {
        form.blocks.push({ type: 'image', media_id: item.id, alt: '', url: item.thumb_url });
    }
}

function addRow(rows: string[][]): void {
    rows.push(rows[0].map(() => ''));
}

function addColumn(rows: string[][]): void {
    rows.forEach((row) => row.push(''));
}

function submit(): void {
    const data = (current: typeof form.data extends () => infer T ? T : never) => ({
        ...current,
        blocks: current.blocks.map((block) => (block.type === 'image' ? { type: 'image', media_id: block.media_id, alt: block.alt } : block)),
    });
    if (props.chart) {
        form.transform(data);
        save('put', `${props.urls.base}/${props.chart.id}`);
    } else {
        form.transform(data);
        save('post', props.urls.base);
    }
}

async function destroy(): Promise<void> {
    if (props.chart && (await confirmAction({ title: t('vani-size-chart::admin.form.delete_size_chart'), message: t('vani-size-chart::admin.form.all_assignments_products_categories_brands'), confirmLabel: t('vani-size-chart::admin.form.delete'), tone: 'danger' })) !== false) {
        router.delete(`${props.urls.base}/${props.chart.id}`);
    }
}
</script>

<template>
    <Head :title="chart ? t('vani-size-chart::admin.form.edit_size_chart') : t('vani-size-chart::admin.form.add_size_chart')" />
    <PageHeader :title="chart ? t('vani-size-chart::admin.form.edit_size_chart') : t('vani-size-chart::admin.form.add_size_chart')">
        <Link :href="urls.base" :class="secondaryButton">{{ t('vani-size-chart::admin.form.back') }}</Link>
        <button v-if="chart && can.manage" type="button" :class="dangerButton" @click="destroy">{{ t('vani-size-chart::admin.form.delete') }}</button>
    </PageHeader>

    <form class="grid gap-6 lg:grid-cols-3" @submit.prevent="submit">
        <div class="space-y-6 lg:col-span-2">
            <section class="space-y-3 rounded-lg border border-slate-200 bg-white p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-medium">{{ t('vani-size-chart::admin.form.content') }}</h2>
                    <div class="flex gap-2 text-sm">
                        <button type="button" :class="secondaryButton" @click="addBlock('table')">{{ t('vani-size-chart::admin.form.table') }}</button>
                        <button type="button" :class="secondaryButton" @click="addBlock('text')">{{ t('vani-size-chart::admin.form.text') }}</button>
                        <button type="button" :class="secondaryButton" @click="addBlock('image')">{{ t('vani-size-chart::admin.form.image') }}</button>
                    </div>
                </div>
                <p v-if="errors.blocks" class="text-sm text-red-600">{{ errors.blocks }}</p>
                <Sortable v-model="form.blocks" v-slot="{ item: block, index, handle }" item-class="space-y-2 rounded border border-slate-200 p-3">
                    <div class="flex items-center justify-between text-xs text-slate-500">
                        <span class="flex items-center gap-1"><SortHandle v-bind="handle" />{{ block.type === 'table' ? t('vani-size-chart::admin.form.table_2') : block.type === 'text' ? t('vani-size-chart::admin.form.text_markdown') : t('vani-size-chart::admin.form.image_2') }}</span>
                        <button type="button" class="text-red-600" @click="form.blocks.splice(index, 1)">{{ t('vani-size-chart::admin.form.remove') }}</button>
                    </div>
                    <template v-if="block.type === 'table'">
                        <div class="overflow-x-auto">
                            <div class="inline-grid items-center gap-1 text-sm" :style="{ gridTemplateColumns: `repeat(${block.rows[0].length}, 6rem) auto` }">
                                <template v-for="(row, r) in block.rows" :key="r">
                                    <input
                                        v-for="(_, c) in row"
                                        :key="c"
                                        v-model="row[c]"
                                        :class="[inputClass, r === 0 || c === 0 ? 'font-medium' : '']"
                                        :aria-label="t('vani-size-chart::admin.form.row_r_column_c', { r: r + 1, c: c + 1 })"
                                    />
                                    <button v-if="r > 0" type="button" class="pl-2 text-left text-xs text-red-600" @click="block.rows.splice(r, 1)">{{ t('vani-size-chart::admin.form.remove_row') }}</button>
                                    <span v-else />
                                </template>
                            </div>
                        </div>
                        <div class="flex gap-2 text-xs">
                            <button type="button" class="underline" @click="addRow(block.rows)">{{ t('vani-size-chart::admin.form.row') }}</button>
                            <button type="button" class="underline" @click="addColumn(block.rows)">{{ t('vani-size-chart::admin.form.column') }}</button>
                            <button v-if="block.rows[0].length > 2" type="button" class="underline" @click="block.rows.forEach((row) => row.pop())">{{ t('vani-size-chart::admin.form.last_column') }}</button>
                        </div>
                        <p class="text-xs text-slate-500">{{ t('vani-size-chart::admin.form.first_row_first_column_headers') }}</p>
                    </template>
                    <RichTextField v-else-if="block.type === 'text'" :disabled="!can.manage" v-model="block.markdown" :label="t('vani-size-chart::admin.form.text_markdown')" :rows="4" />
                    <div v-else class="flex items-center gap-3">
                        <img v-if="block.url" :src="block.url" alt="" class="h-20 rounded" />
                        <input v-model="block.alt" :class="inputClass" :placeholder="t('vani-size-chart::admin.form.image_description_alt')" />
                    </div>
                </Sortable>
                <MediaPicker v-model:open="picking" :title="t('vani-size-chart::admin.form.choose_image_size_chart')" :multiple="true" @select="onPicked" />
            </section>

            <section class="space-y-3 rounded-lg border border-slate-200 bg-white p-5">
                <label class="flex items-center gap-2 text-sm font-medium"><input v-model="form.advisor_enabled" type="checkbox" /> {{ t('vani-size-chart::admin.form.size_suggestion_height_weight') }}</label>
                <div v-if="form.advisor_enabled" class="space-y-2">
                    <div v-for="(rule, index) in form.advisor_rules" :key="index" class="grid grid-cols-7 items-center gap-2 text-sm">
                        <input v-model="rule.size" :class="inputClass" placeholder="Size" />
                        <input v-model.number="rule.height_min" :class="inputClass" type="number" :placeholder="t('vani-size-chart::admin.form.height_from')" />
                        <input v-model.number="rule.height_max" :class="inputClass" type="number" :placeholder="t('vani-size-chart::admin.form.height')" />
                        <input v-model.number="rule.weight_min" :class="inputClass" type="number" :placeholder="t('vani-size-chart::admin.form.weight_from')" />
                        <input v-model.number="rule.weight_max" :class="inputClass" type="number" :placeholder="t('vani-size-chart::admin.form.weight')" />
                        <input v-model="rule.note" :class="inputClass" :placeholder="t('vani-size-chart::admin.form.note')" />
                        <button type="button" class="text-xs text-red-600" @click="form.advisor_rules.splice(index, 1)">{{ t('vani-size-chart::admin.form.remove') }}</button>
                        <p v-for="field in ['size', 'height_max', 'weight_max']" v-show="errors[`advisor_rules.${index}.${field}`]" :key="field" class="col-span-7 text-xs text-red-600">{{ errors[`advisor_rules.${index}.${field}`] }}</p>
                    </div>
                    <button type="button" class="text-sm underline" @click="form.advisor_rules.push({ size: '', height_min: null, height_max: null, weight_min: null, weight_max: null, note: '' })">{{ t('vani-size-chart::admin.form.rule') }}</button>
                    <p class="text-xs text-slate-500">{{ t('vani-size-chart::admin.form.height_cm_weight_kg_first') }}</p>
                </div>
            </section>
        </div>

        <div class="space-y-4 self-start rounded-lg border border-slate-200 bg-white p-5">
            <FormField v-for="option in locales" :key="option.code" :label="t('vani-size-chart::admin.form.name_label_default_locale', { label: option.label, default_locale: option.code === defaultLocale ? ' *' : '' })" :error="errors[`names.${option.code}`]">
                <input v-model="form.names[option.code]" :class="inputClass" />
            </FormField>
            <FormField :label="t('vani-size-chart::admin.form.chart_unit')" :error="errors.base_unit">
                <Select v-model="form.base_unit" :options="units.map((unit) => ({ value: unit, label: unit }))" />
            </FormField>
            <FormField :label="t('vani-size-chart::admin.form.let_customers_switch')" :error="errors.display_unit">
                <Select
                    v-model="form.display_unit"
                    :options="units.filter((unit) => unit !== form.base_unit).map((unit) => ({ value: unit, label: unit }))"
                    :empty-label="t('vani-size-chart::admin.form.no_switching')"
                    :empty-value="null"
                />
            </FormField>
            <label class="flex items-center gap-2 text-sm"><input v-model="form.is_default" type="checkbox" /> {{ t('vani-size-chart::admin.form.store_default_chart') }}</label>
            <label class="flex items-center gap-2 text-sm"><input v-model="form.active" type="checkbox" /> {{ t('vani-size-chart::admin.form.active') }}</label>
            <button v-if="can.manage" type="submit" :class="primaryButton" class="w-full" :disabled="form.processing">{{ t('vani-size-chart::admin.form.save') }}</button>
        </div>
    </form>
</template>
