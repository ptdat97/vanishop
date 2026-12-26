<script setup lang="ts">
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import FormField from '@admin/Components/FormField.vue';
import FormSaveBar from '@admin/Components/FormSaveBar.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Sortable from '@admin/Components/Sortable.vue';
import SortHandle from '@admin/Components/SortHandle.vue';
import { useAdminForm } from '@admin/forms';
import { inputClass } from '@admin/styles';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type State = 'on' | 'off' | 'missing';
type Row = { type: string; label: string; channels: Record<string, State> };

const props = defineProps<{
    baseUrl: string;
    templatesUrl: string;
    /** Theo thứ tự ưu tiên đang lưu. */
    channels: Array<{ code: string; label: string }>;
    mode: 'all' | 'first';
    /** null = không giới hạn giờ. */
    marketingHours: { from: string; to: string } | null;
    rows: Row[];
    can: { manage: boolean };
}>();

const { form, save } = useAdminForm({ mode: props.mode, order: props.channels.map((channel) => channel.code), marketing_hours: { from: props.marketingHours?.from ?? '', to: props.marketingHours?.to ?? '' } });
const errors = computed(() => form.errors as Record<string, string | undefined>);
const modes = ['all', 'first'] as const;
const labels = computed(() => Object.fromEntries(props.channels.map((channel) => [channel.code, channel.label])));
const columns = computed(() => [
    { key: 'label', label: t('notification::admin.channels_index.event') },
    ...props.channels.map((channel) => ({ key: channel.code, label: channel.label })),
]);
const pending = ref(false);

function submit(): void {
    save('put', props.baseUrl, { preserveScroll: true });
}

function toggle(row: Row, channel: string, on: boolean): void {
    router.post(`${props.baseUrl}/toggle`, { type: row.type, channel, on }, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => (pending.value = true),
        onFinish: () => (pending.value = false),
    });
}
</script>

<template>
    <Head :title="t('notification::admin.channels_index.title')" />
    <PageHeader :title="t('notification::admin.channels_index.title')" :subtitle="t('notification::admin.channels_index.subtitle')" />

    <DataTable :columns="columns" :rows="rows" :row-label="(row) => row.label">
        <template v-for="channel in channels" :key="channel.code" #[`cell-${channel.code}`]="{ row }">
            <Link v-if="row.channels[channel.code] === 'missing' && can.manage" :href="`${templatesUrl}?type=${row.type}&channel=${channel.code}`" class="text-xs text-blue-700 hover:underline">
                {{ t('notification::admin.channels_index.create_template') }}
            </Link>
            <span v-else-if="row.channels[channel.code] === 'missing'" class="text-xs text-slate-400">{{ t('notification::admin.channels_index.no_template') }}</span>
            <input
                v-else
                type="checkbox"
                :checked="row.channels[channel.code] === 'on'"
                :disabled="!can.manage || pending"
                :aria-label="t('notification::admin.channels_index.toggle_label', { event: row.label, channel: channel.label })"
                :data-toggle="`${row.type}:${channel.code}`"
                @change="toggle(row, channel.code, ($event.target as HTMLInputElement).checked)"
            />
        </template>
    </DataTable>

    <form class="mt-6 space-y-4 rounded-lg border border-slate-200 bg-white p-4 text-sm" data-delivery-form @submit.prevent="submit">
        <fieldset :disabled="!can.manage" data-marketing-hours>
            <legend class="mb-1 font-medium">{{ t('notification::admin.channels_index.marketing_hours') }}</legend>
            <p class="mb-3 text-xs text-slate-500">{{ t('notification::admin.channels_index.marketing_hours_help') }}</p>
            <div class="flex flex-wrap gap-4">
                <FormField :label="t('notification::admin.channels_index.marketing_from')" :error="errors['marketing_hours.from']">
                    <input v-model="form.marketing_hours.from" type="time" :class="[inputClass, 'w-32']" />
                </FormField>
                <FormField :label="t('notification::admin.channels_index.marketing_to')" :error="errors['marketing_hours.to']">
                    <input v-model="form.marketing_hours.to" type="time" :class="[inputClass, 'w-32']" />
                </FormField>
            </div>
        </fieldset>
        <fieldset v-if="channels.length > 1" :disabled="!can.manage" class="space-y-2">
            <legend class="mb-2 font-medium">{{ t('notification::admin.channels_index.mode') }}</legend>
            <label v-for="mode in modes" :key="mode" class="flex items-start gap-2">
                <input v-model="form.mode" type="radio" name="mode" :value="mode" class="mt-0.5" />
                <span>
                    {{ t(`notification::admin.channels_index.modes.${mode}`) }}
                    <span class="block text-xs text-slate-500">{{ t(`notification::admin.channels_index.modes.${mode}_help`) }}</span>
                </span>
            </label>
        </fieldset>
        <p v-else class="text-slate-500">{{ t('notification::admin.channels_index.one_channel') }}</p>
        <div v-if="channels.length > 1 && form.mode === 'first'">
            <p class="mb-2 font-medium">{{ t('notification::admin.channels_index.order') }}</p>
            <Sortable v-model="form.order" v-slot="{ item, index, handle }" :item-label="(code) => labels[code]" :disabled="!can.manage" list-class="max-w-sm space-y-2">
                <div class="flex items-center gap-2 rounded-md border border-slate-200 px-3 py-2">
                    <SortHandle v-if="can.manage" v-bind="handle" />
                    <span class="tabular-nums text-slate-400">{{ index + 1 }}</span>
                    <span>{{ labels[item] }}</span>
                </div>
            </Sortable>
        </div>
        <FormSaveBar v-if="can.manage" :processing="form.processing" :dirty="form.isDirty" />
    </form>
</template>
