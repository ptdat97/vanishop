<script setup lang="ts">
import AdminButton from '@admin/Components/AdminButton.vue';
import Dialog from '@admin/Components/Dialog.vue';
import { t } from '@admin/i18n';
import { computed, ref } from 'vue';

export type Preview = {
    subject: string;
    text: string;
    html: string | null;
    meta: Record<string, unknown> | null;
    unknown: string[];
};

/** Tin dựng với dữ liệu mẫu. HTML nằm trong iframe sandbox: không chạy script, bấm link trong thư không rời trang. */
const props = defineProps<{ preview: Preview | null }>();
const open = defineModel<boolean>('open', { default: false });

const widths = { desktop: '680px', phone: '375px' } as const;
const device = ref<keyof typeof widths>('desktop');
const devices = computed(() => [
    { key: 'desktop' as const, label: t('notification::admin.templates_index.preview_desktop') },
    { key: 'phone' as const, label: t('notification::admin.templates_index.preview_phone') },
]);
const document = computed(() => props.preview?.html?.replace('<head>', '<head><base target="_blank">') ?? null);
const unknown = computed(() => (props.preview?.unknown ?? []).join(', '));
</script>

<template>
    <Dialog v-model:open="open" :title="t('notification::admin.templates_index.preview')" :subtitle="t('notification::admin.templates_index.preview_help')" size="large">
        <template v-if="document" #actions>
            <div class="flex gap-2">
                <AdminButton v-for="item in devices" :key="item.key" :variant="device === item.key ? 'primary' : 'secondary'" :aria-pressed="device === item.key" @click="device = item.key">{{ item.label }}</AdminButton>
            </div>
        </template>
        <div v-if="preview" data-template-preview class="flex min-h-0 flex-1 flex-col gap-3 text-sm">
            <p v-if="unknown" role="alert" class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-amber-900">{{ t('notification::admin.templates_index.preview_unknown', { names: unknown }) }}</p>
            <p v-if="preview.subject" class="rounded-lg border border-slate-200 bg-white px-3 py-2">
                <span class="text-slate-500">{{ t('notification::admin.templates_index.subject_email') }}:</span> <strong>{{ preview.subject }}</strong>
            </p>
            <iframe
                v-if="document"
                :srcdoc="document"
                sandbox=""
                :title="t('notification::admin.templates_index.preview')"
                class="mx-auto min-h-0 w-full flex-1 rounded-lg border border-slate-200 bg-white"
                :style="{ maxWidth: widths[device] }"
            />
            <p v-else-if="preview.text" class="rounded-lg border border-slate-200 bg-white p-3 whitespace-pre-line">{{ preview.text }}</p>
            <pre v-if="preview.meta" class="overflow-x-auto rounded-lg border border-slate-200 bg-white p-3 text-xs">{{ JSON.stringify(preview.meta, null, 2) }}</pre>
        </div>
    </Dialog>
</template>
