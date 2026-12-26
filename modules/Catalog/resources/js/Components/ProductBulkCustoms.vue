<script setup lang="ts">
import AdminButton from '@admin/Components/AdminButton.vue';
import FormField from '@admin/Components/FormField.vue';
import Offcanvas from '@admin/Components/Offcanvas.vue';
import Select from '@admin/Components/Select.vue';
import { t } from '@admin/i18n';
import { inputClass } from '@admin/styles';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

/** Điền xuất xứ (và dữ liệu hải quan khi bán ra nước ngoài) cho các sản phẩm đã chọn; ô để trống giữ nguyên dữ liệu của từng sản phẩm. */
const props = defineProps<{ ids: number[]; url: string; countries: Array<{ value: string; label: string }>; abroad: boolean }>();
const emit = defineEmits<{ saved: [] }>();

const open = ref(false);
const title = computed(() => t(props.abroad ? 'catalog::admin.bulk_customs.title' : 'catalog::admin.bulk_customs.title_origin'));
const form = useForm<{ ids: number[]; hs_code: string; origin_country: string | null; description: string }>({ ids: [], hs_code: '', origin_country: null, description: '' });
const hasChanges = computed(() => form.hs_code.trim() !== '' || form.origin_country !== null || form.description.trim() !== '');

function start(): void {
    if (props.ids.length === 0) return;

    form.reset();
    form.clearErrors();
    form.ids = [...props.ids];
    open.value = true;
}

function submit(): void {
    if (!hasChanges.value || form.processing) return;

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
        <AdminButton :disabled="!ids.length || form.processing" data-bulk-customs @click="start">{{ title }}</AdminButton>
        <Offcanvas
            :open="open"
            :title="title"
            :subtitle="t('catalog::admin.products_index.count_selected', { count: form.ids.length })"
            @update:open="(value) => { if (!form.processing) open = value; }"
        >
            <form id="product-bulk-customs" class="space-y-4" @submit.prevent="submit">
                <p class="text-sm text-slate-600">{{ t('catalog::admin.bulk_customs.hint') }}</p>
                <FormField v-if="abroad" :label="t('catalog::admin.products_form.hs_code')" :hint="t('catalog::admin.products_form.hs_code_hint')" :error="form.errors.hs_code">
                    <input v-model="form.hs_code" :class="inputClass" inputmode="numeric" maxlength="14" :disabled="form.processing" data-hs-code />
                </FormField>
                <FormField for="bulk-customs-country" :label="t('catalog::admin.products_form.origin_country')" :error="form.errors.origin_country">
                    <Select id="bulk-customs-country" v-model="form.origin_country" :options="countries" :empty-label="t('catalog::admin.bulk_customs.keep_country')" :empty-value="null" :disabled="form.processing" />
                </FormField>
                <FormField v-if="abroad" :label="t('catalog::admin.products_form.customs_description')" :hint="t('catalog::admin.products_form.customs_description_hint')" :error="form.errors.description">
                    <input v-model="form.description" :class="inputClass" maxlength="255" lang="en" :disabled="form.processing" data-customs-description />
                </FormField>
                <p v-if="form.errors.ids" class="text-sm text-red-600" role="alert">{{ form.errors.ids }}</p>
            </form>
            <template #footer="{ close }">
                <AdminButton variant="primary" type="submit" form="product-bulk-customs" :disabled="!hasChanges || form.processing">
                    {{ t(form.processing ? 'catalog::admin.products_index.saving' : 'catalog::admin.products_index.save') }}
                </AdminButton>
                <AdminButton :disabled="form.processing" @click="close">{{ t('catalog::admin.products_index.cancel') }}</AdminButton>
            </template>
        </Offcanvas>
    </div>
</template>
