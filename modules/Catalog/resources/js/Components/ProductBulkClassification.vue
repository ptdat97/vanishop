<script setup lang="ts">
import AdminButton from '@admin/Components/AdminButton.vue';
import Offcanvas from '@admin/Components/Offcanvas.vue';
import FormField from '@admin/Components/FormField.vue';
import MultiSelect from '@admin/Components/MultiSelect.vue';
import Select from '@admin/Components/Select.vue';
import { t } from '@admin/i18n';
import { recordOptions } from '@admin/options';
import { useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

type Option = { id: number; label: string };
type Classification = {
    brand_id?: number | null;
    category_add?: number[];
    category_remove?: number[];
    collection_add?: number[];
    collection_remove?: number[];
};

const props = defineProps<{
    ids: number[];
    url: string;
    options: Record<'brands' | 'categories' | 'collections', Option[]>;
}>();
const emit = defineEmits<{ saved: [] }>();

const open = ref(false);
const brand = ref<number | '' | null>('');
const selection = reactive({
    category_add: [] as number[],
    category_remove: [] as number[],
    collection_add: [] as number[],
    collection_remove: [] as number[],
});
const form = useForm<{ ids: number[]; changes: Classification }>({ ids: [], changes: {} });
const fields = [
    { key: 'category_add', group: 'categories', label: t('catalog::admin.bulk_classification.category_add') },
    { key: 'category_remove', group: 'categories', label: t('catalog::admin.bulk_classification.category_remove') },
    { key: 'collection_add', group: 'collections', label: t('catalog::admin.bulk_classification.collection_add') },
    { key: 'collection_remove', group: 'collections', label: t('catalog::admin.bulk_classification.collection_remove') },
] as const;
const classificationOptions = computed(() => ({
    categories: recordOptions(props.options.categories),
    collections: recordOptions(props.options.collections),
}));
const availableFields = computed(() => fields.filter(({ group }) => classificationOptions.value[group].length));
const brandOptions = computed(() => [
    { value: null, label: t('catalog::admin.bulk_classification.remove_brand') },
    ...recordOptions(props.options.brands),
]);
const changes = computed<Classification>(() => {
    const result: Classification = {};
    if (brand.value !== '') {
        result.brand_id = brand.value;
    }
    for (const { key } of fields) {
        if (selection[key].length) {
            result[key] = selection[key];
        }
    }

    return result;
});
const hasChanges = computed(() => Object.keys(changes.value).length > 0);
const hasConflict = computed(() => selection.category_add.some((id) => selection.category_remove.includes(id))
    || selection.collection_add.some((id) => selection.collection_remove.includes(id)));
const errors = computed(() => [...new Set(Object.values(form.errors))]);

function start(): void {
    if (props.ids.length === 0) return;

    form.clearErrors();
    form.ids = [...props.ids];
    brand.value = '';
    for (const { key } of fields) {
        selection[key] = [];
    }
    open.value = true;
}

function submit(): void {
    if (!hasChanges.value || hasConflict.value || form.processing) return;

    form.changes = changes.value;
    form.post(props.url, {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            emit('saved');
        },
    });
}
</script>

<template>
    <div>
        <AdminButton :disabled="!ids.length || form.processing" @click="start">{{ t('catalog::admin.bulk_classification.title') }}</AdminButton>
        <Offcanvas
            :open="open"
            :title="t('catalog::admin.bulk_classification.title')"
            :subtitle="t('catalog::admin.products_index.count_selected', { count: form.ids.length })"
            @update:open="(value) => { if (!form.processing) open = value; }"
        >
            <form id="product-bulk-classification" class="space-y-4" @submit.prevent="submit">
                <FormField for="bulk-classification-brand" :label="t('catalog::admin.products_index.brand')">
                    <Select
                        id="bulk-classification-brand"
                        v-model="brand"
                        :options="brandOptions"
                        :empty-label="t('catalog::admin.bulk_classification.keep_brand')"
                        :disabled="form.processing"
                    />
                </FormField>
                <FormField v-for="field in availableFields" :key="field.key" :for="`bulk-classification-${field.key}`" :label="field.label">
                    <MultiSelect :id="`bulk-classification-${field.key}`" v-model="selection[field.key]" :options="classificationOptions[field.group]" :disabled="form.processing" />
                </FormField>
                <p v-if="hasConflict" class="text-sm text-red-600" role="alert">{{ t('catalog::admin.bulk_classification.conflict') }}</p>
                <ul v-if="errors.length" class="space-y-1 text-sm text-red-600" role="alert">
                    <li v-for="error in errors" :key="error">{{ error }}</li>
                </ul>
            </form>
            <template #footer="{ close }">
                <AdminButton variant="primary" type="submit" form="product-bulk-classification" :disabled="!hasChanges || hasConflict || form.processing">
                    {{ t(form.processing ? 'catalog::admin.products_index.saving' : 'catalog::admin.products_index.save') }}
                </AdminButton>
                <AdminButton :disabled="form.processing" @click="close">{{ t('catalog::admin.products_index.cancel') }}</AdminButton>
            </template>
        </Offcanvas>
    </div>
</template>
