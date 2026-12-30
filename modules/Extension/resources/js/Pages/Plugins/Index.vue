
<script setup lang="ts">
import { t } from '@admin/i18n';
import AdminButton from '@admin/Components/AdminButton.vue';
import AdminPanel from '@admin/Components/AdminPanel.vue';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Select from '@admin/Components/Select.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { confirmAction } from '@admin/confirm';
import { codeOptions, labelOptions } from '@admin/options';
import { inputClass } from '@admin/styles';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PluginIcon from '../../Components/PluginIcon.vue';
import { type PluginLabels, pluginStatusTone } from '../../pluginLabels';

type BulkAction = 'install' | 'enable' | 'disable' | 'uninstall' | 'upgrade';

type BulkResult = {
    action: BulkAction;
    completed: string[];
    skipped: string[];
    failed: Array<{ id: string; message: string }>;
};

type Plugin = {
    id: string;
    name: string;
    description: string | null;
    author: string | null;
    version: string;
    installed_version: string | null;
    kind: string;
    bundled: boolean;
    status: string;
    error: string | null;
    health: {
        status: 'ok' | 'warning' | 'error';
        message: string;
        checked_at: string;
    } | null;
    has_icon: boolean;
    upgrade_available: boolean;
    pending_migrations: number;
    has_settings: boolean;
    actions: BulkAction[];
};

const props = defineProps<{
    baseUrl: string;
    bulkUrl: string;
    bulkLimit: number;
    canManage: boolean;
    labels: PluginLabels;
    plugins: Plugin[];
    kinds: string[];
    invalid: string[];
}>();

const page = usePage();

const selected = ref<string[]>([]);
const processing = ref(false);

const result = computed(
    () => page.flash?.pluginBulkResult as BulkResult | undefined,
);

const selectedPlugins = computed(() => {
    const ids = new Set(selected.value);

    return props.plugins.filter((plugin) => ids.has(plugin.id));
});

const actions = computed<Record<BulkAction, string>>(() => ({
    install: t('extension::admin.plugins_index.bulk_install'),
    enable: t('extension::admin.plugins_index.bulk_enable'),
    disable: t('extension::admin.plugins_index.bulk_disable'),
    uninstall: t('extension::admin.plugins_index.bulk_uninstall'),
    upgrade: t('extension::admin.plugins_index.bulk_upgrade'),
}));

/** Plugin có bản mới trong code (manifest > bản đã cài) hoặc còn migration chưa chạy: chọn nhanh để nâng cấp hàng loạt. */
const upgradable = computed(() =>
    props.plugins.filter((plugin) => plugin.actions.includes('upgrade')),
);

function selectUpgradable(): void {
    selected.value = upgradable.value
        .slice(0, props.bulkLimit)
        .map((plugin) => plugin.id);
}

const applicable = (action: BulkAction): boolean =>
    selectedPlugins.value.some((plugin) =>
        plugin.actions.includes(action),
    );

const resultSummary = computed(() => {
    if (!result.value) return '';

    const { action, completed, skipped, failed } = result.value;

    return t('extension::admin.plugins_index.bulk_summary', {
        action: actions.value[action],
        completed: completed.length,
        skipped: skipped.length,
        failed: failed.length,
    });
});

async function runBulk(action: BulkAction): Promise<void> {
    const ids = [...selected.value];

    if (
        processing.value ||
        ids.length === 0 ||
        ids.length > props.bulkLimit ||
        !applicable(action)
    ) {
        return;
    }

    processing.value = true;

    try {
        const confirmed = await confirmAction({
            title: actions.value[action],
            message: t('extension::admin.plugins_index.bulk_confirm', {
                count: ids.length,
            }),
            details:
                action === 'uninstall'
                    ? [t('extension::admin.plugins_index.bulk_keep_data')]
                    : action === 'upgrade'
                      ? [t('extension::admin.plugins_index.bulk_upgrade_migrations')]
                      : undefined,
            confirmLabel: actions.value[action],
            tone:
                action === 'disable' || action === 'uninstall'
                    ? 'danger'
                    : 'primary',
        });

        // confirmAction: false khi huỷ, chuỗi (rỗng khi không hỏi lý do) khi đồng ý.
        if (confirmed === false) {
            processing.value = false;
            return;
        }

        router.post(
            props.bulkUrl,
            { action, ids },
            {
                preserveScroll: true,
                onSuccess: () => {
                    if (action === 'uninstall' || action === 'upgrade') {
                        selected.value = [];
                    }
                },
                onFinish: () => {
                    processing.value = false;
                },
            },
        );
    } catch (error) {
        processing.value = false;
        console.error('Plugin bulk action failed:', error);
    }
}

const q = ref('');
const kind = ref('');
/** Hệ thống: `vani:install` tự cài và bật (manifest `bundled`); bổ sung: cửa hàng tự chọn. */
const origin = ref('');
const status = ref('');

const shown = computed(() => {
    const term = q.value.trim().toLowerCase();

    return props.plugins.filter(
        (plugin) =>
            (
                !term ||
                [
                    plugin.name,
                    plugin.id,
                    plugin.description ?? '',
                    plugin.author ?? '',
                ].some((text) =>
                    text.toLowerCase().includes(term),
                )
            ) &&
            (!origin.value || plugin.bundled === (origin.value === 'system')) &&
            (!kind.value || plugin.kind === kind.value) &&
            (!status.value || plugin.status === status.value),
    );
});

const origins = labelOptions({
    system: t('extension::admin.plugins_index.system'),
    optional: t('extension::admin.plugins_index.optional'),
});

const usedKinds = computed(() =>
    props.kinds.filter((code) =>
        props.plugins.some((plugin) => plugin.kind === code),
    ),
);

/**
 * Cột manage dành riêng cho UI thao tác.
 * Không sử dụng key actions vì row.actions
 * là dữ liệu nghiệp vụ chứa danh sách hành động.
 */
const columns = [
    {
        key: 'name',
        label: 'Plugin',
    },
    {
        key: 'kind',
        label: t('extension::admin.plugins_index.type'),
    },
    {
        key: 'version',
        label: t('extension::admin.plugins_index.version'),
    },
    {
        key: 'status',
        label: t('extension::admin.plugins_index.status'),
    },
    {
        key: 'manage',
        label: '',
        align: 'right' as const,
        class: 'whitespace-nowrap',
    },
];
</script>

<template>
    <div>
        <Head title="Plugin" />

        <PageHeader
            title="Plugin"
            :subtitle="t('extension::admin.plugins_index.subtitle', { count: plugins.length })"
        />

        <!-- Filters -->
        <div class="mb-3 flex flex-wrap gap-2">
            <input
                v-model="q"
                :class="[inputClass, 'w-72']"
                :placeholder="
                    t('extension::admin.plugins_index.name_id_description_author')
                "
            />

            <div class="w-48">
                <Select
                    id="plugin-origin"
                    v-model="origin"
                    :options="origins"
                    :empty-label="
                        t('extension::admin.plugins_index.all_origins')
                    "
                    :aria-label="
                        t('extension::admin.plugins_index.origin')
                    "
                />
            </div>

            <div class="w-48">
                <Select
                    v-model="kind"
                    :options="codeOptions(usedKinds, labels.plugin_kind)"
                    :empty-label="
                        t('extension::admin.plugins_index.all_types')
                    "
                    :aria-label="
                        t('extension::admin.plugins_index.plugin_type')
                    "
                />
            </div>

            <div class="w-48">
                <Select
                    v-model="status"
                    :options="labelOptions(labels.plugin_status)"
                    :empty-label="
                        t('extension::admin.plugins_index.all_statuses')
                    "
                    :aria-label="
                        t('extension::admin.plugins_index.status')
                    "
                />
            </div>

            <AdminButton
                v-if="canManage && upgradable.length"
                variant="secondary"
                class="ml-auto"
                :disabled="processing"
                data-plugin-select-upgradable
                @click="selectUpgradable"
            >
                {{
                    t('extension::admin.plugins_index.select_upgradable', {
                        count: upgradable.length,
                    })
                }}
            </AdminButton>
        </div>

        <!-- Bulk result -->
        <AdminPanel
            v-if="result"
            as="section"
            class="mb-4 space-y-2 p-4 text-sm"
            aria-live="polite"
            data-plugin-bulk-result
        >
            <h2 class="font-medium">
                {{ resultSummary }}
            </h2>

            <ul
                v-if="result.failed.length"
                class="space-y-1 text-red-700"
            >
                <li
                    v-for="failure in result.failed"
                    :key="failure.id"
                    class="whitespace-pre-line"
                >
                    <code>{{ failure.id }}</code>
                    —
                    {{ failure.message }}
                </li>
            </ul>

            <p
                v-if="result.skipped.length"
                class="text-slate-600"
            >
                {{
                    t(
                        result.action === 'upgrade'
                            ? 'extension::admin.plugins_index.bulk_skipped_upgrade'
                            : 'extension::admin.plugins_index.bulk_skipped',
                        { ids: result.skipped.join(', ') },
                    )
                }}
            </p>
        </AdminPanel>

        <!-- Plugins table -->
        <DataTable
            v-model:selected="selected"
            :columns="columns"
            :rows="shown"
            :row-key="(plugin) => plugin.id"
            :row-label="(plugin) => plugin.name"
            :row-url="(plugin) => `${baseUrl}/${plugin.id}`"
            :selection-key="(plugin) => plugin.id"
            :selectable="canManage"
            :loading="processing"
            :row-class="() => 'align-top'"
            :empty-text="
                plugins.length
                    ? t('extension::admin.plugins_index.no_matching_plugins')
                    : t('extension::admin.plugins_index.no_plugins_custom_plugin_yet')
            "
        >
            <!-- Bulk actions -->
            <template #bulk>
                <AdminButton
                    v-for="(label, action) in actions"
                    :key="action"
                    :variant="
                        action === 'uninstall'
                            ? 'danger'
                            : 'secondary'
                    "
                    :disabled="
                        processing ||
                        selected.length > bulkLimit ||
                        !applicable(action)
                    "
                    :data-plugin-bulk="action"
                    @click="runBulk(action)"
                >
                    {{ label }}
                </AdminButton>

                <p
                    v-if="selected.length > bulkLimit"
                    class="text-sm text-amber-700"
                >
                    {{
                        t('extension::admin.plugins_index.bulk_limit', {
                            limit: bulkLimit,
                        })
                    }}
                </p>
            </template>

            <!-- Plugin name -->
            <template #cell-name="{ row }">
                <div class="flex gap-3">
                    <PluginIcon
                        :src="
                            row.has_icon
                                ? `${baseUrl}/${row.id}/icon`
                                : null
                        "
                        :name="row.name"
                    />

                    <div class="min-w-0">
                        <span class="font-medium">
                            {{ row.name }}
                        </span>

                        <span
                            v-if="row.bundled"
                            class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600"
                            :title="
                                t('extension::admin.plugins_index.system_plugin_vaniinstall_installs_enables')
                            "
                        >
                            {{ t('extension::admin.plugins_index.system') }}
                        </span>

                        <div class="text-xs text-slate-500">
                            {{ row.id }}

                            <span v-if="row.author">
                                · {{ row.author }}
                            </span>
                        </div>

                        <div
                            v-if="row.description"
                            class="mt-0.5 text-xs text-slate-600"
                        >
                            {{ row.description }}
                        </div>

                        <div
                            v-if="row.error"
                            class="text-xs text-red-600"
                        >
                            {{ row.error }}
                        </div>

                        <div
                            v-if="
                                row.health &&
                                row.health.status !== 'ok'
                            "
                            class="text-xs"
                            :class="
                                row.health.status === 'error'
                                    ? 'text-red-600'
                                    : 'text-amber-700'
                            "
                        >
                            {{
                                row.health.status === 'error'
                                    ? t('extension::admin.plugins_index.error')
                                    : t('extension::admin.plugins_index.warning')
                            }}:
                            {{ row.health.message }}
                        </div>
                    </div>
                </div>
            </template>

            <!-- Plugin type -->
            <template #cell-kind="{ row }">
                {{ labels.plugin_kind[row.kind] ?? row.kind }}
            </template>

            <!-- Version -->
            <template #cell-version="{ row }">
                {{ row.installed_version ?? row.version }}

                <div
                    v-if="row.upgrade_available"
                    class="text-xs text-indigo-600"
                >
                    {{
                        row.version === row.installed_version
                            ? t(
                                  'extension::admin.plugins_index.pending_migrations',
                                  { count: row.pending_migrations },
                              )
                            : t(
                                  'extension::admin.plugins_index.version_version_available',
                                  { version: row.version },
                              )
                    }}
                </div>
            </template>

            <!-- Status -->
            <template #cell-status="{ row }">
                <StatusBadge
                    :label="
                        labels.plugin_status[row.status] ?? row.status
                    "
                    :tone="pluginStatusTone(row.status)"
                />
            </template>

            <!-- Management -->
            <template #cell-manage="{ row }">
                <Link
                    v-if="row.has_settings"
                    :href="`${baseUrl}/${row.id}/settings`"
                    class="text-indigo-600 hover:underline"
                >
                    {{
                        t('extension::admin.plugins_index.settings')
                    }}
                </Link>
            </template>
        </DataTable>

        <!-- Invalid plugins -->
        <ul
            v-if="invalid.length"
            class="mt-4 space-y-1 text-sm text-red-600"
        >
            <li
                v-for="message in invalid"
                :key="message"
            >
                {{ message }}
            </li>
        </ul>
    </div>
</template>
