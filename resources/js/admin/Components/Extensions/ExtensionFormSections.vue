<script setup lang="ts">
import MoneyInput from '@admin/Components/MoneyInput.vue';
import PriceInput from '@admin/Components/PriceInput.vue';
import RichTextField from '@admin/Components/RichTextField.vue';
import AdminPanel from '@admin/Components/AdminPanel.vue';
import DateInput from '@admin/Components/DateInput.vue';
import FormField from '@admin/Components/FormField.vue';
import MediaField from '@admin/Components/Media/MediaField.vue';
import Select from '@admin/Components/Select.vue';
import { inputClass } from '@admin/styles';
import type { ExtensionSection, ExtensionValues } from '@admin/types';

/** Phần form do plugin khai báo — render chung theo kiểu trường; lỗi lấy theo khoá extensions.<input>.<section>.<field>. */
const props = defineProps<{ sections: ExtensionSection[]; errors: Record<string, string | undefined> }>();
const values = defineModel<ExtensionValues>({ required: true });
const id = (section: ExtensionSection, field: string): string => `ext-${section.plugin}-${section.key}-${field}`.replace(/[^a-z0-9-]/gi, '-');
const options = (options: Record<string, string>): Array<{ value: string; label: string }> => Object.entries(options).map(([value, label]) => ({ value, label }));
const error = (section: ExtensionSection, field: string): string | undefined => props.errors[`extensions.${section.input}.${section.key}.${field}`];
</script>

<template>
    <AdminPanel as="section" v-for="section in sections" :key="`${section.plugin}:${section.key}`" class="space-y-3 p-4 [&_[id]]:scroll-mt-36" :data-extension="`${section.plugin}:${section.key}`">
        <h2 class="font-semibold">{{ section.label }}</h2>
        <FormField v-for="field in section.fields" :key="field.key" :label="field.label + (field.required ? ' *' : '')" :for="id(section, field.key)" :hint="field.help ?? undefined" :error="error(section, field.key)">
            <RichTextField v-if="field.type === 'rich_text'" v-model="values[section.input][section.key][field.key] as string | null" :label="field.label" :rows="3" />
            <textarea v-else-if="field.type === 'text'" :id="id(section, field.key)" v-model="values[section.input][section.key][field.key] as string | null" :class="inputClass" rows="3" />
            <Select
                v-else-if="field.type === 'select'"
                :id="id(section, field.key)"
                v-model="values[section.input][section.key][field.key] as string | null"
                :options="options(field.options)"
                empty-label="—"
                :empty-value="null"
            />
            <DateInput v-else-if="field.type === 'date'" :id="id(section, field.key)" v-model="values[section.input][section.key][field.key] as string | null" />
            <input v-else-if="field.type === 'bool'" :id="id(section, field.key)" v-model="values[section.input][section.key][field.key] as boolean" type="checkbox" />
            <MediaField v-else-if="field.type === 'media' || field.type === 'video'" v-model="values[section.input][section.key][field.key] as number | null" :kind="field.type === 'video' ? 'video' : 'image'" :label="field.label.toLowerCase()" />
            <component :is="field.selling_price ? PriceInput : MoneyInput" v-else-if="field.type === 'money'" :id="id(section, field.key)" v-model="values[section.input][section.key][field.key] as number | null" />
            <input v-else :id="id(section, field.key)" v-model="values[section.input][section.key][field.key] as string | null" :class="inputClass" :type="field.type === 'int' ? 'number' : 'text'" />
        </FormField>
    </AdminPanel>
</template>
