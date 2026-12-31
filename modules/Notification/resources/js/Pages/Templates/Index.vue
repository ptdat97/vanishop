<script setup lang="ts">
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Select from '@admin/Components/Select.vue';
import { confirmAction } from '@admin/confirm';
import { HttpError, postJson } from '@admin/http';
import { useAdminForm, useLeaveGuard } from '@admin/forms';
import { dangerButton, inputClass, primaryButton, secondaryButton } from '@admin/styles';
import { toast } from '@admin/toast';
import { useStoreLocales } from '@admin/locales';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import TemplatePreview, { type Preview } from '../../Components/TemplatePreview.vue';

type Template = {
    id: number;
    type: string;
    channel: string;
    locale: string;
    subject: string | null;
    body: string | null;
    meta: Record<string, unknown> | null;
    active: boolean;
    lock_version: number;
};

const props = defineProps<{
    baseUrl: string;
    types: Record<string, { label: string; variables: string[] }>;
    channels: string[];
    templates: Template[];
    /** `?type=`: mở sẵn mẫu của loại tin này (đã có → sửa, chưa có → tạo từ mẫu mặc định). */
    focus: { type: string; channel: string; exact: boolean; subject: string; body: string } | null;
    can: { manage: boolean };
}>();

const { locales, defaultLocale } = useStoreLocales();
const editing = ref<Template | null>(null);
const creating = ref(false);
const { form, save } = useAdminForm({
    type: 'order_placed',
    channel: 'mail',
    locale: defaultLocale,
    subject: '',
    body: '',
    meta_json: '',
    active: true,
    lock_version: 0,
}, {
    leaveGuard: false,
    lockVersion: () => props.templates.find((template) => template.id === editing.value?.id)?.lock_version,
});
useLeaveGuard(() => (creating.value || editing.value !== null) && form.isDirty);
const metaError = ref<string | null>(null);
const typeOptions = computed(() => Object.entries(props.types).map(([value, type]) => ({ value, label: type.label })));
const localeOptions = locales.map((option) => ({ value: option.code, label: option.label }));
const columns = [
    { key: 'type', label: t('notification::admin.templates_index.message_type') },
    { key: 'channel', label: t('notification::admin.templates_index.channel'), class: 'font-mono text-xs' },
    { key: 'body', label: t('notification::admin.templates_index.content'), class: 'max-w-md text-xs whitespace-pre-line text-slate-600' },
    { key: 'actions', label: '', align: 'right' as const, class: 'whitespace-nowrap' },
];
const variableHint = computed(() => (props.types[form.type]?.variables ?? []).map((name) => '{' + '{ ' + name + ' }' + '}').join(', '));

function open(template: Template | null): void {
    editing.value = template;
    creating.value = template === null;
    form.defaults({
        type: template?.type ?? 'order_placed',
        channel: template?.channel ?? 'mail',
        locale: template?.locale ?? defaultLocale,
        subject: template?.subject ?? '',
        body: template?.body ?? '',
        meta_json: template?.meta ? JSON.stringify(template.meta, null, 2) : '',
        active: template?.active ?? true,
        lock_version: template?.lock_version ?? 0,
    });
    form.reset();
    form.clearErrors();
    metaError.value = null;
}

onMounted(() => {
    const focus = props.focus;
    if (!focus || !props.can.manage) return;
    const mine = props.templates.filter((template) => template.type === focus.type && (!focus.exact || template.channel === focus.channel));
    const existing = mine.find((template) => template.locale === defaultLocale) ?? mine[0];
    if (existing) {
        open(existing);
        return;
    }
    open(null);
    form.defaults({ ...form.data(), type: focus.type, channel: focus.channel, subject: focus.subject, body: focus.body });
    form.reset();
});

/** Tham số kênh đã đọc từ ô JSON; `undefined` khi JSON sai (đã báo lỗi ở ô). */
function parseMeta(): Record<string, unknown> | null | undefined {
    metaError.value = null;
    try {
        return form.meta_json.trim() === '' ? null : JSON.parse(form.meta_json);
    } catch {
        metaError.value = t('notification::admin.templates_index.invalid_json');
        return undefined;
    }
}

const preview = ref<Preview | null>(null);
const previewOpen = ref(false);
const previewing = ref(false);
const hasContent = computed(() => form.body.trim() !== '' || form.meta_json.trim() !== '');

async function showPreview(): Promise<void> {
    const meta = parseMeta();
    if (meta === undefined || previewing.value) return;
    previewing.value = true;
    try {
        preview.value = await postJson<Preview>(`${props.baseUrl}/preview`, { type: form.type, channel: form.channel, locale: form.locale, subject: form.subject, body: form.body, meta });
        previewOpen.value = true;
    } catch (error) {
        toast(error instanceof HttpError ? error.message : t('notification::admin.templates_index.preview_failed'), 'error');
    } finally {
        previewing.value = false;
    }
}

function submit(): void {
    const meta = parseMeta();
    if (meta === undefined) return;
    form.transform((data) => ({
        ...data,
        meta,
        meta_json: undefined,
    }));
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            editing.value = null;
            creating.value = false;
        },
    };
    if (editing.value) save('put', `${props.baseUrl}/${editing.value.id}`, options);
    else save('post', props.baseUrl, options);
}

async function remove(template: Template): Promise<void> {
    if ((await confirmAction({ title: t('notification::admin.templates_index.delete_message_template'), confirmLabel: t('notification::admin.templates_index.delete'), tone: 'danger' })) !== false) {
        router.delete(`${props.baseUrl}/${template.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="t('notification::admin.templates_index.message_templates')" />
    <PageHeader :title="t('notification::admin.templates_index.message_templates')" :subtitle="t('notification::admin.templates_index.transactional_messages_type_channel_variables')">
        <button v-if="can.manage" :class="primaryButton" @click="open(null)">{{ t('notification::admin.templates_index.add_template') }}</button>
    </PageHeader>

    <form v-if="creating || editing" data-template-form class="mb-6 space-y-3 rounded-lg border border-slate-200 bg-white p-4 text-sm" @submit.prevent="submit">
        <div class="grid gap-3 md:grid-cols-3">
            <label>
                {{ t('notification::admin.templates_index.message_type') }}
                <Select v-model="form.type" :options="typeOptions" :aria-label="t('notification::admin.templates_index.message_type')" />
            </label>
            <label>
                {{ t('notification::admin.templates_index.channel') }}
                <input v-model="form.channel" :class="inputClass" list="notification-channels" />
                <datalist id="notification-channels">
                    <option v-for="channel in channels" :key="channel" :value="channel" />
                </datalist>
            </label>
            <label>
                {{ t('notification::admin.templates_index.language') }}
                <Select v-model="form.locale" :options="localeOptions" :aria-label="t('notification::admin.templates_index.language')" />
            </label>
        </div>
        <label class="block">
            {{ t('notification::admin.templates_index.subject_email') }}
            <input v-model="form.subject" :class="inputClass" />
            <span v-if="form.errors.subject" class="text-xs text-red-600">{{ form.errors.subject }}</span>
        </label>
        <label class="block">
            {{ t('notification::admin.templates_index.content') }}
            <textarea v-model="form.body" rows="5" :class="inputClass" />
            <span v-if="form.errors.body" class="text-xs text-red-600">{{ form.errors.body }}</span>
            <span v-if="form.errors.type" class="text-xs text-red-600">{{ form.errors.type }}</span>
        </label>
        <label class="block">
            {{ t('notification::admin.templates_index.channel_parameters_json') }}
            <textarea v-model="form.meta_json" rows="3" :class="[inputClass, 'font-mono text-xs']" />
            <span v-if="metaError" class="text-xs text-red-600">{{ metaError }}</span>
        </label>
        <p class="text-xs text-slate-500">{{ t('notification::admin.templates_index.available_variables_variable_hint', { variable_hint: variableHint }) }}</p>
        <p v-if="form.channel === 'mail'" class="text-xs text-slate-500">{{ t('notification::admin.templates_index.mail_layout_hint') }}</p>
        <label class="flex items-center gap-2"><input v-model="form.active" type="checkbox" /> {{ t('notification::admin.templates_index.use') }}</label>
        <div class="flex gap-2">
            <button type="submit" :class="primaryButton" :disabled="form.processing">{{ t('notification::admin.templates_index.save') }}</button>
            <button type="button" data-preview :class="secondaryButton" :disabled="!hasContent || previewing" @click="showPreview">{{ t('notification::admin.templates_index.preview') }}</button>
            <button type="button" :class="secondaryButton" @click="((editing = null), (creating = false))">{{ t('notification::admin.templates_index.cancel') }}</button>
        </div>
    </form>
    <TemplatePreview v-model:open="previewOpen" :preview="preview" />

    <DataTable :columns="columns" :rows="templates" :row-class="() => 'align-top'" :row-click="can.manage ? open : undefined" :empty-text="t('notification::admin.templates_index.no_message_templates_yet')">
        <template #cell-type="{ row }">
            {{ types[row.type]?.label ?? row.type }}
            <div class="font-mono text-xs text-slate-400">{{ row.type }} · {{ row.locale }}<span v-if="!row.active"> {{ t('notification::admin.templates_index.off') }}</span></div>
        </template>
        <template #cell-body="{ row }">{{ row.subject ? `${row.subject}\n` : '' }}{{ row.body }}</template>
        <template #cell-actions="{ row }">
            <button v-if="can.manage" :class="dangerButton" @click="remove(row)">{{ t('notification::admin.templates_index.delete') }}</button>
        </template>
    </DataTable>
</template>
