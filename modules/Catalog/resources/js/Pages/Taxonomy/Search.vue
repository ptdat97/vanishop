<script setup lang="ts">
import { t } from '@admin/i18n';
import AdminButton from '@admin/Components/AdminButton.vue';
import AdminPanel from '@admin/Components/AdminPanel.vue';
import FormField from '@admin/Components/FormField.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import { inputClass } from '@admin/styles';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{ synonymsUrl: string; synonyms: string; canManage: boolean }>();

const form = useForm({ synonyms: props.synonyms });
</script>

<template>
    <div>
        <Head :title="t('catalog::admin.taxonomy_search.title')" />
        <PageHeader :title="t('catalog::admin.taxonomy_search.title')" :subtitle="t('catalog::admin.taxonomy_search.subtitle')" />

        <AdminPanel as="form" class="max-w-3xl p-4" @submit.prevent="form.put(synonymsUrl, { preserveScroll: true })">
            <FormField :label="t('catalog::admin.taxonomy_search.synonyms')" :hint="t('catalog::admin.taxonomy_search.synonyms_hint')" :error="form.errors.synonyms">
                <textarea v-model="form.synonyms" name="synonyms" rows="12" :class="inputClass" :disabled="!canManage" :placeholder="t('catalog::admin.taxonomy_search.synonyms_placeholder')" />
            </FormField>
            <AdminButton v-if="canManage" type="submit" class="mt-3" :disabled="form.processing">{{ t('catalog::admin.taxonomy_search.save') }}</AdminButton>
        </AdminPanel>
    </div>
</template>
