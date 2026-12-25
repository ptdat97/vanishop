<script setup lang="ts">
import { confirmAction } from '@admin/confirm';
import { t } from '@admin/i18n';
import { useListQuery } from '@admin/list';
import AdminButton from '@admin/Components/AdminButton.vue';
import AdminPanel from '@admin/Components/AdminPanel.vue';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import type { ListPageProps } from '@admin/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type State = 'sending' | 'sent' | 'delivered' | 'failed';

interface TemplateRow {
    id: number;
    template_id: string;
    name: string;
    status: string;
    enabled: boolean;
    params: string;
    reason: string | null;
}

interface MessageRow {
    id: number;
    purpose: 'notification' | 'otp';
    template_id: string;
    state: State;
    error: string | null;
    created_at: string;
    delivered_at: string | null;
}

/** Admin → Hệ thống → Zalo (vani.zalo-zns). Không hiện số điện thoại hay nội dung tin: tra ở Nhật ký gửi tin. */
const props = defineProps<{
    account: {
        configured: boolean;
        connected: boolean;
        oa_id: string | null;
        expires_at: string | null;
        synced_at: string | null;
        daily_quota: number | null;
        remaining_quota: number | null;
        last_error: string | null;
    };
    templates: TemplateRow[];
    pagination: ListPageProps;
    messages: MessageRow[];
    urls: { connect: string; disconnect: string; sync: string; settings: string; callback: string; webhook: string };
}>();

const page = usePage();
const list = useListQuery(() => page.url.split('?')[0]);
const visit = (target = 1, perPage = props.pagination.per_page): void => list.visit({ page: target, per_page: perPage });

const facts = computed(() => [
    { key: 'oa_id', value: props.account.oa_id },
    { key: 'expires_at', value: props.account.expires_at },
    { key: 'synced_at', value: props.account.synced_at },
    { key: 'quota', value: props.account.daily_quota === null ? null : `${props.account.remaining_quota ?? '—'} / ${props.account.daily_quota}` },
    { key: 'last_error', value: props.account.last_error },
]);

const templateColumns = computed(() => [
    { key: 'name', label: t('vani-zalo-zns::admin.index.name'), class: 'font-medium' },
    { key: 'template_id', label: t('vani-zalo-zns::admin.index.template_id'), class: 'font-mono text-xs' },
    { key: 'params', label: t('vani-zalo-zns::admin.index.params') },
    { key: 'status', label: t('vani-zalo-zns::admin.index.status') },
]);
const messageColumns = computed(() => [
    { key: 'created_at', label: t('vani-zalo-zns::admin.index.created_at') },
    { key: 'purpose', label: t('vani-zalo-zns::admin.index.purpose') },
    { key: 'template_id', label: t('vani-zalo-zns::admin.index.template_id'), class: 'font-mono text-xs' },
    { key: 'state', label: t('vani-zalo-zns::admin.index.status') },
    { key: 'delivered_at', label: t('vani-zalo-zns::admin.index.delivered_at') },
    { key: 'error', label: t('vani-zalo-zns::admin.index.error') },
]);
const tones: Record<State, 'neutral' | 'info' | 'success' | 'danger'> = { sending: 'neutral', sent: 'info', delivered: 'success', failed: 'danger' };
const knownStatuses = ['ENABLE', 'PENDING_REVIEW', 'REJECT', 'DISABLE', 'DELETE'];
const templateStatus = (status: string): string => (knownStatuses.includes(status) ? t(`vani-zalo-zns::admin.template_status.${status}`) : status);

const busy = ref(false);
const options = { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) };
async function disconnect(): Promise<void> {
    if ((await confirmAction({ title: t('vani-zalo-zns::admin.index.disconnect'), message: t('vani-zalo-zns::admin.index.disconnect_confirm'), tone: 'danger' })) !== false) {
        router.delete(props.urls.disconnect, options);
    }
}
</script>

<template>
    <div class="space-y-6">
        <Head :title="t('vani-zalo-zns::admin.index.title')" />
        <PageHeader :title="t('vani-zalo-zns::admin.index.title')" :subtitle="t('vani-zalo-zns::admin.index.subtitle')">
            <template #badges>
                <StatusBadge :label="account.connected ? t('vani-zalo-zns::admin.index.connected') : t('vani-zalo-zns::admin.index.not_connected')" :tone="account.connected ? 'success' : 'warning'" />
            </template>
            <AdminButton as-child><Link :href="urls.settings">{{ t('vani-zalo-zns::admin.index.settings') }}</Link></AdminButton>
            <template v-if="account.connected">
                <AdminButton variant="danger" :disabled="busy" @click="disconnect">{{ t('vani-zalo-zns::admin.index.disconnect') }}</AdminButton>
                <AdminButton :disabled="busy" @click="router.post(urls.sync, {}, options)">{{ t('vani-zalo-zns::admin.index.sync') }}</AdminButton>
            </template>
            <AdminButton v-if="account.configured" :variant="account.connected ? 'secondary' : 'primary'" :disabled="busy" @click="router.post(urls.connect, {}, options)">
                {{ account.connected ? t('vani-zalo-zns::admin.index.reconnect') : t('vani-zalo-zns::admin.index.connect') }}
            </AdminButton>
        </PageHeader>

        <AdminPanel as="section" class="p-4 sm:p-5">
            <dl v-if="account.connected" class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="fact in facts" :key="fact.key">
                    <dt class="text-slate-500">{{ t(`vani-zalo-zns::admin.index.${fact.key}`) }}</dt>
                    <dd class="mt-0.5 break-words text-slate-900">{{ fact.value ?? '—' }}</dd>
                </div>
            </dl>
            <div class="text-sm" :class="{ 'mt-4 border-t border-slate-200 pt-4': account.connected }">
                <p class="text-slate-500">{{ t('vani-zalo-zns::admin.index.setup') }}</p>
                <p class="mt-2">{{ t('vani-zalo-zns::admin.index.callback') }}: <code class="break-all">{{ urls.callback }}</code></p>
                <p class="mt-1">{{ t('vani-zalo-zns::admin.index.webhook') }}: <code class="break-all">{{ urls.webhook }}</code></p>
            </div>
        </AdminPanel>

        <section>
            <h2 class="mb-3 text-base font-medium text-slate-900">{{ t('vani-zalo-zns::admin.index.templates') }}</h2>
            <DataTable :columns="templateColumns" :rows="templates" :row-label="(row) => row.name || row.template_id" :empty-text="t('vani-zalo-zns::admin.index.empty_templates')">
                <template #cell-status="{ row }">
                    <StatusBadge :label="templateStatus(row.status)" :tone="row.enabled ? 'success' : 'neutral'" />
                    <div v-if="row.reason" class="mt-1 text-xs text-slate-500">{{ row.reason }}</div>
                </template>
            </DataTable>
        </section>

        <section>
            <h2 class="mb-3 text-base font-medium text-slate-900">{{ t('vani-zalo-zns::admin.index.messages') }}</h2>
            <DataTable :columns="messageColumns" :rows="messages" :list="list" :row-label="(row) => row.created_at" :empty-text="t('vani-zalo-zns::admin.index.empty_messages')">
                <template #cell-purpose="{ row }">{{ t(`vani-zalo-zns::admin.purpose.${row.purpose}`) }}</template>
                <template #cell-state="{ row }"><StatusBadge :label="t(`vani-zalo-zns::admin.state.${row.state}`)" :tone="tones[row.state]" /></template>
                <template #cell-delivered_at="{ row }">{{ row.delivered_at ?? '—' }}</template>
                <template #cell-error="{ row }">{{ row.error ?? '—' }}</template>
            </DataTable>
            <Pagination :page="pagination" @change="visit" @per-page-change="(size) => visit(1, size)" />
        </section>
    </div>
</template>
