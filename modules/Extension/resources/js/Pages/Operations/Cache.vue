<script setup lang="ts">
import { t } from '@admin/i18n';
import AdminButton from '@admin/Components/AdminButton.vue';
import AdminPanel from '@admin/Components/AdminPanel.vue';
import DataTable from '@admin/Components/DataTable.vue';
import FormField from '@admin/Components/FormField.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { confirmAction } from '@admin/confirm';
import { inputClass } from '@admin/styles';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type CacheGroupRow = { key: string; section: string; label: string; description: string };

/**
 * Admin → Hệ thống → Tác vụ vận hành → Bộ nhớ đệm: xếp từ ảnh hưởng nhỏ tới lớn — một trang, từng phần, toàn bộ.
 */
const props = defineProps<{
    baseUrl: string;
    clearAllUrl: string | null;
    clearAllBlocked: string | null;
    canClear: boolean;
    labels: { cache_section: Record<string, string> };
    status: {
        healthy: boolean;
        store: string;
        mode: 'app' | 'cdn' | 'off';
        ttl_minutes: number;
        cdn_minutes: number | null;
        pending: number;
        processed_at: string | null;
        late: boolean;
    };
    groups: CacheGroupRow[];
}>();

const selected = ref<string[]>([]);
const processing = ref(false);
const page = useForm({ url: '' });
const selectedGroups = computed(() => props.groups.filter((group) => selected.value.includes(group.key)));
const modeText = computed(() => t(`extension::admin.operations_cache.modes.${props.status.mode}`, { minutes: props.status.ttl_minutes, cdn: props.status.cdn_minutes ?? 0 }));

const columns = [
    { key: 'label', label: t('extension::admin.operations_cache.part') },
    { key: 'section', label: t('extension::admin.operations_cache.section'), class: 'whitespace-nowrap text-xs text-slate-600' },
];

function post(url: string, data: Record<string, string[]> = {}, onSuccess?: () => void): void {
    processing.value = true;
    router.post(url, data, { preserveScroll: true, onSuccess, onFinish: () => (processing.value = false) });
}

function refreshPage(): void {
    if (page.processing) return;
    page.post(`${props.baseUrl}/page`, { preserveScroll: true, onSuccess: () => page.reset() });
}

async function refreshSelected(): Promise<void> {
    const groups = selectedGroups.value;
    if (processing.value || groups.length === 0) return;
    const confirmed = await confirmAction({
        title: t('extension::admin.operations_cache.refresh_confirm', { count: groups.length }),
        message: t('extension::admin.operations_cache.refresh_warning'),
        details: groups.map((group) => group.label),
        confirmLabel: t('extension::admin.operations_cache.refresh'),
    });
    if (confirmed === false) return;
    post(`${props.baseUrl}/clear`, { keys: groups.map((group) => group.key) }, () => (selected.value = []));
}

async function clearAll(): Promise<void> {
    if (props.clearAllUrl === null || processing.value) return;
    const confirmed = await confirmAction({
        title: t('extension::admin.settings_index.clear_cache_confirm'),
        message: t('extension::admin.operations_cache.refresh_warning'),
        confirmLabel: t('extension::admin.settings_index.clear_cache'),
    });
    if (confirmed === false) return;
    post(props.clearAllUrl);
}
</script>

<template>
    <div class="space-y-6">
        <Head :title="t('extension::admin.operations_cache.title')" />
        <PageHeader :title="t('extension::admin.operations_cache.title')" :subtitle="t('extension::admin.operations_cache.subtitle')">
            <template #badges>
                <StatusBadge :label="t(`extension::admin.operations_cache.${status.healthy ? 'store_ok' : 'store_down'}`)" :tone="status.healthy ? 'success' : 'danger'" data-cache-health />
            </template>
        </PageHeader>

        <AdminPanel as="section" class="space-y-3 p-5 text-sm">
            <dl class="grid gap-4 sm:grid-cols-3">
                <div>
                    <dt class="text-slate-500">{{ t('extension::admin.operations_cache.mode') }}</dt>
                    <dd class="mt-1 font-medium text-slate-900">{{ modeText }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ t('extension::admin.operations_cache.processed_at') }}</dt>
                    <dd class="mt-1 font-medium text-slate-900">{{ status.processed_at ?? t('extension::admin.operations_cache.never') }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ t('extension::admin.operations_cache.pending') }}</dt>
                    <dd class="mt-1 flex flex-wrap items-center gap-3 font-medium text-slate-900">
                        <span data-cache-pending>{{ status.pending || t('extension::admin.operations_cache.pending_none') }}</span>
                        <AdminButton v-if="canClear && (status.pending > 0 || status.late)" variant="text" :disabled="processing" data-cache-apply @click="post(`${baseUrl}/pending`)">
                            {{ t('extension::admin.operations_cache.apply_pending') }}
                        </AdminButton>
                    </dd>
                </div>
            </dl>
            <p v-if="!status.healthy" class="text-red-700" role="alert">{{ t('extension::admin.operations_cache.store_down_hint', { store: status.store }) }}</p>
            <p v-else-if="status.late" class="text-amber-700" data-cache-late>{{ t('extension::admin.operations_cache.late_hint') }}</p>
            <p v-if="status.cdn_minutes !== null" class="text-slate-600" data-cache-cdn>{{ t('extension::admin.operations_cache.cdn_hint', { minutes: status.cdn_minutes }) }}</p>
        </AdminPanel>

        <AdminPanel v-if="canClear" as="section" class="p-5">
            <h2 class="text-base font-semibold text-slate-900">{{ t('extension::admin.operations_cache.page_title') }}</h2>
            <form class="mt-3 flex flex-wrap items-start gap-3" @submit.prevent="refreshPage">
                <FormField class="min-w-0 flex-[1_1_20rem]" :label="t('extension::admin.operations_cache.page_url')" :hint="t('extension::admin.operations_cache.page_hint')" :error="page.errors.url" required>
                    <input v-model="page.url" name="url" :class="[inputClass, 'w-full']" maxlength="2048" autocomplete="off" />
                </FormField>
                <AdminButton type="submit" variant="primary" class="sm:mt-6" :disabled="page.processing || page.url.trim() === ''" data-cache-page>
                    {{ t('extension::admin.operations_cache.page_submit') }}
                </AdminButton>
            </form>
        </AdminPanel>

        <section>
            <h2 class="mb-3 text-base font-semibold text-slate-900">{{ t('extension::admin.operations_cache.parts_title') }}</h2>
            <DataTable
                v-model:selected="selected"
                :columns="columns"
                :rows="groups"
                :row-key="(group) => group.key"
                :row-label="(group) => group.label"
                :selection-key="(group) => group.key"
                :selectable="canClear"
                :loading="processing"
                :row-class="() => 'align-top'"
                :empty-text="t('extension::admin.operations_cache.empty')"
            >
                <template #bulk>
                    <AdminButton variant="secondary" :disabled="processing || selectedGroups.length === 0" data-cache-refresh @click="refreshSelected">
                        {{ t('extension::admin.operations_cache.refresh') }}
                    </AdminButton>
                </template>
                <template #cell-label="{ row }">
                    <div class="font-medium text-slate-900">{{ row.label }}</div>
                    <div class="mt-0.5 max-w-2xl text-xs text-slate-500">{{ row.description }}</div>
                </template>
                <template #cell-section="{ row }">{{ labels.cache_section[row.section] ?? row.section }}</template>
            </DataTable>
        </section>

        <AdminPanel v-if="clearAllUrl" as="section" class="flex flex-wrap items-center justify-between gap-4 p-5 text-sm">
            <div class="max-w-2xl">
                <h2 class="text-base font-semibold text-slate-900">{{ t('extension::admin.operations_cache.all_title') }}</h2>
                <p class="mt-1 text-slate-600">{{ clearAllBlocked ?? t('extension::admin.settings_index.cache_hint') }}</p>
            </div>
            <AdminButton variant="danger" :disabled="processing || clearAllBlocked !== null" data-cache-clear-all @click="clearAll">
                {{ t('extension::admin.settings_index.clear_cache') }}
            </AdminButton>
        </AdminPanel>
    </div>
</template>
