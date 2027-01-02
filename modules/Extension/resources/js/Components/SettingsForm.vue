<script setup lang="ts">
import MoneyInput from '@admin/Components/MoneyInput.vue';
import AdminButton from '@admin/Components/AdminButton.vue';
import FormSaveBar from '@admin/Components/FormSaveBar.vue';
import RichTextField from '@admin/Components/RichTextField.vue';
import { copyText } from '@admin/clipboard';
import { t } from '@admin/i18n';
import { confirmAction } from '@admin/confirm';
import { useDateTime } from '@admin/datetime';
import { router } from '@inertiajs/vue3';
import { ref, useId } from 'vue';
import { toast } from '@admin/toast';
import { useAdminForm } from '@admin/forms';
import MediaField from '@admin/Components/Media/MediaField.vue';
import Select from '@admin/Components/Select.vue';
import { labelOptions } from '@admin/options';
import { inputClass, secondaryButton } from '@admin/styles';

type StorefrontKey = { id: string; last_used_at: string | null; revoke_url: string };

export type SettingField = {
    key: string;
    label: string;
    type: 'string' | 'secret' | 'text' | 'rich_text' | 'int' | 'money' | 'bool' | 'select' | 'media';
    help: string | null;
    options: Record<string, string>;
    is_set: boolean;
    value: unknown;
    effective: unknown;
    storefront_keys?: StorefrontKey[];
    editable?: boolean;
    missing_permission?: string | null;
};

/** Form cấu hình theo SettingDefinition — dùng ở Admin → Cài đặt và trang cấu hình riêng của plugin. */
const props = defineProps<{ action: string; namespace: string; fields: SettingField[]; title?: string; subtitle?: string }>();

const toInput = (field: SettingField): string => {
    if (!field.is_set || field.value === null || field.value === undefined) return '';
    if (field.type === 'bool') return field.value ? '1' : '0';
    return String(field.value);
};
const formatDate = useDateTime();
const revoking = ref(false);
const generatedKeyField = ref<string>();
const formId = useId();
const { form, save } = useAdminForm({
    namespace: props.namespace,
    values: Object.fromEntries(props.fields.map((field) => [field.key, toInput(field)])) as Record<string, string>,
});
const booleanOptions = [
    { value: '1', label: t('extension::admin.settings_form.yes') },
    { value: '0', label: t('extension::admin.settings_form.no') },
];
function effectiveLabel(field: SettingField): string {
    const value = field.effective;
    if (value === null || value === undefined || value === '') return '—';
    return field.type === 'select' ? field.options[String(value)] ?? String(value) : String(value);
}

function submit(): void {
    const keys = props.fields.filter((field) => field.type === 'secret').map((field) => field.key);
    form.transform((data) => ({
        ...data,
        values: Object.fromEntries(props.fields.filter((field) => field.editable !== false).map((field) => [field.key, data.values[field.key]])),
    }));
    const clearSecrets = (): void => {
        for (const key of keys) form.values[key] = '';
        generatedKeyField.value = undefined;
    };
    save('put', props.action, { onSuccess: clearSecrets, onFinish: clearSecrets });
}

function generateStorefrontKey(field: string): void {
    const bytes = crypto.getRandomValues(new Uint8Array(32));
    form.values[field] = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
    generatedKeyField.value = field;
    form.clearErrors(`values.${field}`);
}

async function copyStorefrontKey(field: string): Promise<void> {
    if (await copyText(form.values[field])) {
        toast(t('extension::admin.settings_form.storefront_key_copied'));
        return;
    }

    const input = document.getElementById(`${formId}-${field}`);
    if (input instanceof HTMLInputElement) {
        input.focus();
        input.select();
    }
}

async function revoke(key: StorefrontKey): Promise<void> {
    if (revoking.value || form.processing) return;
    if (await confirmAction({
        title: t('extension::admin.settings_form.storefront_key_confirm', { id: key.id }),
        confirmLabel: t('extension::admin.settings_form.storefront_key_revoke'),
        tone: 'danger',
    }) === false) return;

    revoking.value = true;
    router.delete(key.revoke_url, { preserveScroll: true, onFinish: () => (revoking.value = false) });
}
</script>

<template>
    <div>
    <form :id="formId" class="min-w-0 space-y-4 rounded-xl border border-slate-200 bg-white p-5 text-sm shadow-sm" @submit.prevent="submit">
        <div v-if="title" class="border-b border-slate-100 pb-4">
            <h2 class="text-base font-semibold text-slate-900">{{ title }}</h2>
            <p v-if="subtitle" class="mt-1 font-mono text-xs text-slate-500">{{ subtitle }}</p>
        </div>
        <div v-for="field in fields" :key="field.key" class="grid gap-2 md:grid-cols-3" :data-setting="field.key">
            <div>
                <div class="font-medium">{{ field.label }}</div>
                <div class="font-mono text-xs text-slate-400">{{ namespace }}.{{ field.key }}</div>
                <div v-if="field.help" class="text-xs text-slate-500">{{ field.help }}</div>
            </div>
            <div>
                <Select
                    v-if="field.type === 'select' || field.type === 'bool'"
                    v-model="form.values[field.key]"
                    :options="field.type === 'bool' ? booleanOptions : labelOptions(field.options)"
                    :disabled="field.editable === false"
                    :empty-label="t('extension::admin.settings_form.default')"
                    :aria-label="field.label"
                />
                <RichTextField v-else-if="field.type === 'rich_text'" v-model="form.values[field.key]" :label="field.label" :disabled="field.editable === false" :images="false" :rows="3" />
                <textarea v-else-if="field.type === 'text'" v-model="form.values[field.key]" rows="3" :class="inputClass" :aria-label="field.label" :placeholder="t('extension::admin.settings_form.default')" />
                <MediaField
                    v-else-if="field.type === 'media'"
                    :model-value="form.values[field.key] ? Number(form.values[field.key]) : null"
                    @update:model-value="(id) => (form.values[field.key] = id ? String(id) : '')"
                />
                <MoneyInput
                    v-else-if="field.type === 'money'"
                    :id="`${formId}-${field.key}`"
                    :model-value="form.values[field.key] === '' || form.values[field.key] === null || form.values[field.key] === undefined ? null : Number(form.values[field.key])"
                    :aria-label="field.label"
                    :disabled="field.editable === false"
                    :placeholder="t('extension::admin.settings_form.default')"
                    @update:model-value="(amount) => (form.values[field.key] = amount === null ? '' : String(amount))"
                />
                <input
                    v-else
                    :id="`${formId}-${field.key}`"
                    v-model="form.values[field.key]"
                    :type="field.type === 'secret' && generatedKeyField !== field.key ? 'password' : field.type === 'int' ? 'number' : 'text'"
                    :class="inputClass"
                    :aria-label="field.label"
                    :disabled="field.editable === false"
                    :placeholder="field.type === 'secret' ? (field.storefront_keys ? t('extension::admin.settings_form.storefront_key_add') : field.is_set ? t('extension::admin.settings_form.set_leave_empty_keep') : t('extension::admin.settings_form.not_set')) : t('extension::admin.settings_form.default')"
                    autocomplete="off"
                    :spellcheck="field.type === 'secret' ? false : undefined"
                />
                <div v-if="field.storefront_keys" class="mt-2 flex flex-wrap gap-2">
                    <AdminButton :disabled="form.processing || revoking" @click="generateStorefrontKey(field.key)">
                        {{ t('extension::admin.settings_form.storefront_key_generate') }}
                    </AdminButton>
                    <AdminButton v-if="generatedKeyField === field.key" :disabled="form.processing || !form.values[field.key]" @click="copyStorefrontKey(field.key)">
                        {{ t('extension::admin.settings_form.storefront_key_copy') }}
                    </AdminButton>
                </div>
                <p v-if="generatedKeyField === field.key" class="mt-2 text-xs text-slate-500">
                    {{ t('extension::admin.settings_form.storefront_key_copy_before_save') }}
                </p>
                <p v-if="field.editable === false" class="text-xs text-slate-500" data-setting-locked>{{ field.missing_permission ? t('extension::admin.settings_form.needs_permission', { permission: field.missing_permission }) : t('extension::admin.settings_form.secret_needs_permission') }}</p>
                <p v-if="form.errors[`values.${field.key}`]" class="text-xs text-red-600">{{ form.errors[`values.${field.key}`] }}</p>
            </div>
            <ul v-if="field.storefront_keys?.length" class="space-y-2" data-storefront-keys>
                <li v-for="key in field.storefront_keys" :key="key.id" class="flex flex-wrap items-center gap-2">
                    <code>{{ key.id }}</code>
                    <span class="text-xs text-slate-500">{{ key.last_used_at ? t('extension::admin.settings_form.storefront_key_used', { time: formatDate(key.last_used_at) }) : t('extension::admin.settings_form.storefront_key_no_usage') }}</span>
                    <button type="button" :class="secondaryButton" :disabled="revoking || form.processing" @click="revoke(key)">{{ t('extension::admin.settings_form.storefront_key_revoke') }}</button>
                </li>
            </ul>
            <div v-if="field.type !== 'secret' && field.type !== 'rich_text'" class="text-xs text-slate-500">
                {{ t('extension::admin.settings_form.effective') }} <strong>{{ effectiveLabel(field) }}</strong>
            </div>
        </div>
        <p v-if="!fields.length" class="text-slate-500">{{ t('extension::admin.settings_form.no_settings') }}</p>
    </form>
    <FormSaveBar v-if="fields.length" :form="formId" :processing="form.processing" :dirty="form.isDirty">
        <template #start><slot name="actions" /></template>
    </FormSaveBar>
    </div>
</template>
