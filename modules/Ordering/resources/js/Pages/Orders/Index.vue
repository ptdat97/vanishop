<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

import { t } from '@admin/i18n';
import { useListQuery, type ListSortState } from '@admin/list';
import { inputClass, primaryButton, secondaryButton } from '@admin/styles';
import type { ExtensionList, ListPageProps } from '@admin/types';

import DataTable from '@admin/Components/DataTable.vue';
import DateInput from '@admin/Components/DateInput.vue';
import Offcanvas from '@admin/Components/Offcanvas.vue';
import FileInput from '@admin/Components/FileInput.vue';
import FormField from '@admin/Components/FormField.vue';
import MoneyText from '@admin/Components/MoneyText.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import Select from '@admin/Components/Select.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import ExtensionActions from '@admin/Components/Extensions/ExtensionActions.vue';
import ExtensionFilters from '@admin/Components/Extensions/ExtensionFilters.vue';
import ListFilterBar from '@admin/Components/ListFilterBar.vue';
import { extensionChips, filterChips } from '@admin/listFilters';
import OrderWorkDialog from '../../Components/OrderWorkDialog.vue';

import {
    customerRiskFlag,
    paymentStatusTone,
    riskTone,
    stageTone,
    type DeliveryHistory,
    type RiskSignal,
} from '../../statusTones';

/* --------------------------------------------------------------------------
 * Types
 * -------------------------------------------------------------------------- */

type Filters = {
    stage: string;
    aged: string;
    actionable: string;
    status: string;
    payment_status: string;
    payment_method: string;
    source: string;
    from: string;
    to: string;
    q: string;
    work_label: string;
    assignee: string;
};

type OrderItem = {
    sku: string;
    quantity: number;
};

type Order = {
    id: number;
    number: string;
    work_labels: string[];
    assignee: string | null;
    placed_at: string;
    age_hours: number | null;
    customer: string;
    phone: string;
    province: string;
    items: OrderItem[];
    total: number;
    currency: string;
    stage: string;
    delivery_issue: string | null;
    order_status: string;
    payment_status: string;
    payment_method: string;
    source: string;
    label: string;
    history: DeliveryHistory | null;
    risks: RiskSignal[];
};

type ToolField = {
    key: string;
    label: string;
    placeholder?: string;
};

type ImportTool = {
    key: string;
    label: string;
    url: string;
    accept?: string;
    max_kb?: number;
    help?: string;
    fields?: ToolField[];
};

type BulkStatusOption = {
    value: string;
    label: string;
    reasons: Array<{
        value: string;
        label: string;
    }>;
};

type SelectOption = {
    value: string;
    label: string;
};

/* --------------------------------------------------------------------------
 * Props
 * -------------------------------------------------------------------------- */

const props = defineProps<{
    baseUrl: string;
    exportUrl: string | null;
    createUrl: string | null;

    filters: Filters;
    sort: ListSortState | null;

    stages: string[];
    actionableStages: string[];
    stageCounts: Record<string, number>;
    agedCount: number;

    statuses: string[];
    work: { url: string | null; labels: string[]; assignees: Record<string, string>; filterAssignees: Record<string, string> };

    bulkStatus: {
        canOverride: boolean;
        options: BulkStatusOption[];
    } | null;

    paymentStatuses: string[];

    labels: {
        order_status: Record<string, string>;
        payment_status: Record<string, string>;
        stage: Record<string, string>;
        delivery_issue: Record<string, string>;
        source: Record<string, string>;
        payment_method: Record<string, string>;
    };

    orders: Order[];
    pagination: ListPageProps;
    extensions: ExtensionList;
    tools: ImportTool[];
}>();

/* --------------------------------------------------------------------------
 * Shared state
 * -------------------------------------------------------------------------- */

const page = usePage();
const list = useListQuery(() => props.baseUrl);

const form = reactive<Filters>({ ...props.filters });

const ext = reactive<Record<string, string>>({
    ...props.extensions.filterValues,
});

const selected = ref<number[]>([]);

const advancedFilterKeys: Array<keyof Filters> = [
    'status',
    'payment_status',
    'payment_method',
    'source',
    'from',
    'to',
    'work_label',
    'assignee',
];

const moreFilters = ref(
    advancedFilterKeys.some((key) => props.filters[key] !== '') ||
    Object.values(props.extensions.filterValues).some((value) => value !== ''),
);

/* --------------------------------------------------------------------------
 * Synchronize Inertia props
 * -------------------------------------------------------------------------- */

watch(
    () => props.filters,
    (filters) => {
        Object.assign(form, filters);
    },
);

watch(
    () => props.extensions.filterValues,
    (values) => {
        for (const key of Object.keys(ext)) {
            if (!(key in values)) {
                delete ext[key];
            }
        }

        Object.assign(ext, values);
    },
);

watch(
    () => [props.pagination.current, props.pagination.per_page, props.orders] as const,
    () => {
        selected.value = [];
    },
);

/* --------------------------------------------------------------------------
 * Filter helpers
 * -------------------------------------------------------------------------- */

function makeOptions(
    values: string[] | Record<string, string>,
    labels: Record<string, string>,
): SelectOption[] {
    const keys = Array.isArray(values) ? values : Object.keys(values);

    return keys.map((value) => ({
        value,
        label: labels[value] ?? value,
    }));
}

const paymentMethodOptions = computed(() =>
    makeOptions(props.labels.payment_method, props.labels.payment_method),
);

const paymentStatusOptions = computed(() =>
    makeOptions(props.paymentStatuses, props.labels.payment_status),
);

const sourceOptions = computed(() =>
    makeOptions(props.labels.source, props.labels.source),
);

const statusOptions = computed(() =>
    makeOptions(props.statuses, props.labels.order_status),
);
const workLabelOptions = computed(() => props.work.labels.map((label) => ({ value: label, label })));
const workAssigneeOptions = computed(() => [
    { value: 'unassigned', label: t('ordering::admin.order_work.unassigned') },
    ...makeOptions(props.work.filterAssignees, props.work.filterAssignees),
]);

/* --------------------------------------------------------------------------
 * Queue tabs
 * -------------------------------------------------------------------------- */

const activeQueue = computed(() => {
    if (form.aged === '24') return 'aged';
    if (form.actionable === '1') return 'actionable';
    if (form.stage !== '') return form.stage;

    return 'all';
});

const totalCount = computed(() =>
    Object.values(props.stageCounts).reduce(
        (sum, count) => sum + count,
        0,
    ),
);

const actionableCount = computed(() =>
    props.actionableStages.reduce(
        (sum, stage) => sum + (props.stageCounts[stage] ?? 0),
        0,
    ),
);

const actionableStageSet = computed(
    () => new Set(props.actionableStages),
);

const queueTabClass = (active: boolean) =>
    active
        ? 'border-slate-900 font-medium text-slate-900'
        : 'border-transparent text-slate-600 hover:text-slate-900';

function openStage(stage: string): void {
    if (
        form.stage === stage &&
        form.aged === '' &&
        form.actionable === ''
    ) {
        return;
    }

    form.stage = stage;
    form.aged = '';
    form.actionable = '';

    search();
}

function toggleActionable(): void {
    const enabled = form.actionable === '1';

    form.stage = '';
    form.aged = '';
    form.actionable = enabled ? '' : '1';

    search();
}

function toggleAgedQueue(): void {
    const enabled = form.aged === '24';

    form.stage = '';
    form.actionable = '';
    form.aged = enabled ? '' : '24';

    search();
}

function clearAged(): void {
    form.aged = '';
    search();
}

/* --------------------------------------------------------------------------
 * Search, sorting and pagination
 * -------------------------------------------------------------------------- */

function search(
    pageNumber = 1,
    pageSize = props.pagination.per_page,
    sortState: ListSortState | null = props.sort,
): void {
    selected.value = [];

    list.visit({
        ...form,
        ext: { ...ext },
        ...list.sortQuery(sortState),
        page: pageNumber,
        per_page: pageSize,
    });
}

function changePageSize(pageSize: number): void {
    search(1, pageSize);
}

/** Chip bộ lọc đang áp — trừ tab hàng đợi (giai đoạn, quá 24 giờ, cần xử lý) đã hiện ở thanh tab. */
const chips = computed(() => [
    ...filterChips([
        { key: 'q', label: t('shared::admin.list_filter_bar.search'), value: props.filters.q },
        { key: 'payment_method', label: t('ordering::admin.orders_index.payment_method'), value: props.filters.payment_method, options: paymentMethodOptions.value },
        { key: 'payment_status', label: t('ordering::admin.orders_index.payment_status'), value: props.filters.payment_status, options: paymentStatusOptions.value },
        { key: 'source', label: t('ordering::admin.orders_index.order_source'), value: props.filters.source, options: sourceOptions.value },
        { key: 'status', label: t('ordering::admin.orders_index.order_status'), value: props.filters.status, options: statusOptions.value },
        { key: 'from', label: t('ordering::admin.orders_index.placed_from'), value: props.filters.from },
        { key: 'to', label: t('ordering::admin.orders_index.placed'), value: props.filters.to },
        { key: 'work_label', label: t('ordering::admin.order_work.label'), value: props.filters.work_label },
        { key: 'assignee', label: t('ordering::admin.order_work.assignee'), value: props.filters.assignee, options: workAssigneeOptions.value },
    ]),
    ...extensionChips(props.extensions.filters, props.extensions.filterValues),
]);

function removeFilter(key: string): void {
    if (key.startsWith('ext.')) {
        ext[key.slice(4)] = '';
    } else {
        form[key as keyof Filters] = '';
    }
    search();
}

function clearFilters(): void {
    const emptyFilters: Filters = {
        stage: '',
        aged: '',
        actionable: '',
        status: '',
        payment_status: '',
        payment_method: '',
        source: '',
        from: '',
        to: '',
        q: '',
        work_label: '',
        assignee: '',
    };

    Object.assign(form, emptyFilters);

    for (const key of Object.keys(ext)) {
        ext[key] = '';
    }

    search();
}

/** URL chi tiết đơn, kèm bộ lọc hiện tại để quay lại đúng danh sách. */
function orderUrl(order: Order): string {
    const query =
        typeof window !== 'undefined'
            ? window.location.search
            : '';

    return `${props.baseUrl}/${order.id}${query}`;
}

/* --------------------------------------------------------------------------
 * Export
 * -------------------------------------------------------------------------- */

/**
 * Export theo query đã áp dụng trên URL.
 * Không sử dụng draft filters chưa submit.
 */
function exportHref(mode: 'orders' | 'lines'): string {
    if (!props.exportUrl) return '';

    const query = new URLSearchParams(
        typeof window !== 'undefined'
            ? window.location.search
            : '',
    );

    query.delete('page');
    query.delete('per_page');
    query.set('mode', mode);

    return `${props.exportUrl}?${query.toString()}`;
}

/* --------------------------------------------------------------------------
 * Table columns and display data
 * -------------------------------------------------------------------------- */

const columns = computed(() => [
    {
        key: 'number',
        label: t('ordering::admin.orders_index.order'),
        sortable: true,
    },
    {
        key: 'customer',
        label: t('ordering::admin.orders_index.customer'),
    },
    {
        key: 'items',
        label: t('ordering::admin.orders_index.products'),
    },
    {
        key: 'total',
        label: t('ordering::admin.orders_index.total'),
        align: 'right' as const,
        sortable: true,
    },
    {
        key: 'stage',
        label: t('ordering::admin.orders_index.stage'),
    },
    {
        key: 'payment_status',
        label: t('ordering::admin.orders_index.payment'),
    },
]);

const displayOrders = computed(() =>
    props.orders.map((order) => ({
        ...order,
        customerRisk: customerRiskFlag(order.history),
    })),
);

function ageText(hours: number | null): string {
    if (hours === null) return '';

    if (hours < 24) {
        return t('ordering::admin.orders_index.hours_hours', {
            hours,
        });
    }

    return t('ordering::admin.orders_index.hours_days', {
        hours: Math.floor(hours / 24),
    });
}

function ageClass(row: Order): string {
    if (
        row.age_hours === null ||
        !actionableStageSet.value.has(row.stage)
    ) {
        return 'text-slate-400';
    }

    if (row.age_hours >= 48) {
        return 'font-medium text-red-600';
    }

    if (row.age_hours >= 24) {
        return 'text-amber-600';
    }

    return 'text-slate-400';
}

/* --------------------------------------------------------------------------
 * Import tools
 * -------------------------------------------------------------------------- */

type ToolFormData = {
    file: File | null;
    [key: string]: string | File | null;
};

const openTool = ref<string | null>(null);

const toolForm = useForm<ToolFormData>({
    file: null,
});

const importErrors = computed(() => {
    const errors = page.props.errors as Record<
        string,
        string | string[]
    >;

    return Object.entries(errors)
        .filter(
            ([key]) =>
                key === 'file' ||
                key === 'import' ||
                key.startsWith('import.'),
        )
        .flatMap(([, message]) =>
            Array.isArray(message) ? message : [message],
        );
});

function resetToolForm(): void {
    toolForm.resetAndClearErrors();

    for (const key of Object.keys(toolForm)) {
        if (
            ![
                'file',
                'data',
                'errors',
                'hasErrors',
                'processing',
                'progress',
                'wasSuccessful',
                'recentlySuccessful',
                'isDirty',
            ].includes(key) &&
            typeof toolForm[key] !== 'function'
        ) {
            delete toolForm[key];
        }
    }

    toolForm.file = null;
}

function toggleTool(key: string): void {
    if (toolForm.processing) return;

    openTool.value = openTool.value === key ? null : key;

    resetToolForm();
}

const currentTool = computed(() => props.tools.find((tool) => tool.key === openTool.value) ?? null);

function closeTool(): void {
    if (toolForm.processing) return;

    openTool.value = null;

    resetToolForm();
}

function submitTool(tool: ImportTool): void {
    if (toolForm.processing || !toolForm.file) return;

    toolForm.post(tool.url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            openTool.value = null;
            resetToolForm();
        },
    });
}

/* --------------------------------------------------------------------------
 * Bulk status
 * -------------------------------------------------------------------------- */

const bulkStatusOpen = ref(false);

const bulkStatusForm = useForm({
    ids: [] as number[],
    status: '',
    reason_code: '',
    reason: '',
});

const bulkStatusAction = computed(() =>
    props.extensions.actions.find(
        (action) => action.key === 'status',
    ),
);

const bulkStatusTarget = computed(() =>
    props.bulkStatus?.options.find(
        (option) => option.value === bulkStatusForm.status,
    ),
);

const canSubmitBulkStatus = computed(
    () =>
        !!bulkStatusAction.value &&
        !!bulkStatusTarget.value &&
        bulkStatusForm.ids.length > 0 &&
        !!bulkStatusForm.reason_code &&
        !bulkStatusForm.processing,
);

watch(
    () => bulkStatusForm.status,
    () => {
        bulkStatusForm.reason_code = '';
        bulkStatusForm.clearErrors(
            'status',
            'reason_code',
            'reason',
        );
    },
);

function openBulkStatus(): void {
    if (!selected.value.length || bulkStatusForm.processing) {
        return;
    }

    bulkStatusForm.resetAndClearErrors();
    bulkStatusForm.ids = [...selected.value];

    bulkStatusOpen.value = true;
}

function submitBulkStatus(): void {
    if (!canSubmitBulkStatus.value) return;

    const action = bulkStatusAction.value;
    if (!action) return;

    bulkStatusForm.post(action.url, {
        preserveScroll: true,
        onSuccess: () => {
            bulkStatusOpen.value = false;
            selected.value = [];
        },
    });
}
</script>

<template>

    <Head :title="t('ordering::admin.orders_index.orders')" />


    <!-- Page header -->
    <PageHeader :title="t('ordering::admin.orders_index.orders')" :subtitle="t('ordering::admin.orders_index.total_orders', {
        total: pagination.total,
    })
        ">
        <a v-if="exportUrl" :href="exportHref('orders')" :class="secondaryButton" data-export="orders">
            {{ t('ordering::admin.orders_index.export_excel') }}
        </a>

        <a v-if="exportUrl" :href="exportHref('lines')" :class="secondaryButton" data-export="lines">
            {{ t('ordering::admin.orders_index.export_sku_line') }}
        </a>

        <Link v-if="createUrl" :href="createUrl" :class="primaryButton" data-create-order>
            {{ t('ordering::admin.orders_index.create_order') }}
        </Link>

        <button v-for="tool in tools" :key="tool.key" type="button" :class="secondaryButton"
            :aria-expanded="openTool === tool.key" :disabled="toolForm.processing" @click="toggleTool(tool.key)">
            {{ tool.label }}
        </button>
    </PageHeader>

    <!-- Import tools: một bảng trượt cho công cụ đang mở -->
    <Offcanvas :open="currentTool !== null" :title="currentTool?.label ?? ''" :dirty="toolForm.file !== null && !toolForm.processing" @update:open="(value) => !value && closeTool()">
        <form v-if="currentTool" id="order-tool-form" class="space-y-3 text-sm" :data-tool="currentTool.key" @submit.prevent="submitTool(currentTool)">
            <p v-if="currentTool.help" class="text-slate-500">{{ currentTool.help }}</p>
            <FileInput :model-value="toolForm.file" :accept="currentTool.accept" :max-kb="currentTool.max_kb ?? null" :progress="toolForm.progress?.percentage ?? null" @update:model-value="toolForm.file = $event as File | null" />
            <label v-for="field in currentTool.fields ?? []" :key="field.key" class="flex flex-col gap-1">
                <span>{{ field.label }}</span>
                <input v-model="toolForm[field.key] as string" :class="inputClass" :placeholder="field.placeholder" />
            </label>
            <ul v-if="importErrors.length" class="space-y-1 rounded bg-red-50 p-3 text-red-700" role="alert">
                <li v-for="(message, index) in importErrors" :key="index">{{ message }}</li>
            </ul>
        </form>
        <template #footer>
            <button type="submit" form="order-tool-form" :class="primaryButton" :disabled="toolForm.processing || !toolForm.file">{{ currentTool?.label }}</button>
        </template>
    </Offcanvas>

    <ul v-if="importErrors.length && !currentTool" class="mb-4 space-y-1 rounded bg-red-50 p-3 text-sm text-red-700" role="alert">
        <li v-for="(message, index) in importErrors" :key="index">
            {{ message }}
        </li>
    </ul>

    <!-- Order queues -->
    <nav class="mb-4 flex gap-1 overflow-x-auto border-b border-slate-200 text-sm" :aria-label="t('ordering::admin.orders_index.order_queue')
        ">
        <button type="button" class="shrink-0 border-b-2 px-3 py-2" :class="queueTabClass(activeQueue === 'all')"
            :aria-current="activeQueue === 'all' ? 'page' : undefined
                " @click="openStage('')">
            {{ t('ordering::admin.orders_index.all') }}

            <span class="text-xs text-slate-400">
                {{ totalCount }}
            </span>
        </button>

        <button type="button" class="flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2" :class="queueTabClass(activeQueue === 'actionable')
            " :aria-pressed="activeQueue === 'actionable'" @click="toggleActionable">
            {{ t('ordering::admin.orders_index.needs_action') }}

            <span class="text-xs text-slate-400">
                {{ actionableCount }}
            </span>
        </button>

        <button v-for="stage in stages" :key="stage" type="button"
            class="flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2"
            :class="queueTabClass(activeQueue === stage)" :aria-current="activeQueue === stage ? 'page' : undefined
                " :data-stage="stage" @click="openStage(stage)">
            {{ labels.stage[stage] ?? stage }}

            <span v-if="
                actionableStageSet.has(stage) &&
                (stageCounts[stage] ?? 0) > 0
            " class="rounded-full bg-amber-100 px-1.5 text-xs font-medium text-amber-800">
                {{ stageCounts[stage] }}
            </span>

            <span v-else class="text-xs text-slate-400">
                {{ stageCounts[stage] ?? 0 }}
            </span>
        </button>

        <button type="button" class="flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2" :class="activeQueue === 'aged'
                ? 'border-red-600 font-medium text-red-700'
                : 'border-transparent text-slate-600 hover:text-slate-900'
            " :aria-pressed="activeQueue === 'aged'" @click="toggleAgedQueue">
            {{ t('ordering::admin.orders_index.over_24_hours') }}

            <span class="text-xs text-slate-400">
                {{ agedCount }}
            </span>
        </button>
    </nav>

    <!-- Aged queue notice -->
    <p v-if="form.aged"
        class="mb-3 flex items-center justify-between gap-3 rounded bg-red-50 px-3 py-2 text-sm text-red-800"
        data-aged-filter>
        {{
            t(
                'ordering::admin.orders_index.showing_orders_not_yet_confirmed',
                { aged: form.aged },
            )
        }}

        <button type="button" class="shrink-0 underline" @click="clearAged">
            {{ t('ordering::admin.orders_index.clear_filter') }}
        </button>
    </p>

    <!-- Filters -->
    <ListFilterBar :list="list" :chips="chips" class="mb-4" @submit="search()" @remove="removeFilter" @clear="clearFilters">
        <div class="w-full space-y-2">
            <div class="grid gap-2 sm:grid-cols-[1fr_auto_auto]">
                <input v-model="form.q" :class="inputClass" :placeholder="t('ordering::admin.orders_index.order_number_phone')
                    " :aria-label="t('ordering::admin.orders_index.search_orders')
                        " />

                <button type="button" :class="secondaryButton" :aria-expanded="moreFilters"
                    @click="moreFilters = !moreFilters">
                    {{ t('ordering::admin.orders_index.filters') }}
                </button>

                <button type="submit" :class="primaryButton" :disabled="list.loading.value">
                    {{ t('ordering::admin.orders_index.filter') }}
                </button>
            </div>

            <div v-if="moreFilters" class="grid gap-2 sm:grid-cols-3 lg:grid-cols-6">
                <ExtensionFilters v-model="ext" :filters="extensions.filters" />

                <Select v-model="form.payment_method" :options="paymentMethodOptions" :empty-label="t(
                    'ordering::admin.orders_index.all_payment_methods',
                )
                    " :aria-label="t('ordering::admin.orders_index.payment_method')
                        " />

                <Select v-model="form.payment_status" :options="paymentStatusOptions" :empty-label="t(
                    'ordering::admin.orders_index.all_payment_statuses',
                )
                    " :aria-label="t('ordering::admin.orders_index.payment_status')
                        " />

                <Select v-model="form.source" :options="sourceOptions" :empty-label="t(
                    'ordering::admin.orders_index.all_order_sources',
                )
                    " :aria-label="t('ordering::admin.orders_index.order_source')
                        " />

                <Select v-model="form.status" :options="statusOptions" :empty-label="t(
                    'ordering::admin.orders_index.all_order_statuses',
                )
                    " :aria-label="t('ordering::admin.orders_index.order_status')
                        " />

                <DateInput v-model="form.from" :aria-label="t('ordering::admin.orders_index.placed_from')
                    " />

                <DateInput v-model="form.to" :aria-label="t('ordering::admin.orders_index.placed')
                    " />
                <Select v-model="form.work_label" :options="workLabelOptions" :empty-label="t('ordering::admin.order_work.all_labels')" :aria-label="t('ordering::admin.order_work.label')" />
                <Select v-model="form.assignee" :options="workAssigneeOptions" :empty-label="t('ordering::admin.order_work.all_assignees')" :aria-label="t('ordering::admin.order_work.assignee')" />
            </div>
        </div>
    </ListFilterBar>

    <!-- Số đơn đang chọn cho trình đọc màn hình (thanh thao tác chỉ hiện khi đã chọn). -->

    <!-- Bulk status -->
    <Offcanvas v-if="bulkStatus" v-model:open="bulkStatusOpen" :title="t('ordering::admin.status_change.submit')
        " :subtitle="t(
            'ordering::admin.orders_index.count_orders_current_page_selected',
            { count: bulkStatusForm.ids.length },
        )
            ">
        <form id="bulk-status-form" class="space-y-3" data-bulk-status @submit.prevent="submitBulkStatus">
            <FormField :label="t('ordering::admin.status_change.new_status')
                " :error="bulkStatusForm.errors.status">
                <Select v-model="bulkStatusForm.status" :options="bulkStatus.options" :empty-label="t('ordering::admin.orders_show.choose_status')
                    " :aria-label="t('ordering::admin.status_change.new_status')
                        " />
            </FormField>

            <template v-if="bulkStatusTarget">
                <FormField :label="t('ordering::admin.status_change.reason')
                    " :error="bulkStatusForm.errors.reason_code">
                    <Select v-model="bulkStatusForm.reason_code" :options="bulkStatusTarget.reasons" :empty-label="t(
                        'ordering::admin.status_change.choose_reason',
                    )
                        " :aria-label="t('ordering::admin.status_change.reason')
                            " />
                </FormField>

                <FormField for="bulk-status-note" :label="t('ordering::admin.status_change.note')
                    " :error="bulkStatusForm.errors.reason" :hint="bulkStatus.canOverride &&
                            ['processing', 'completed'].includes(
                                bulkStatusForm.status,
                            )
                            ? t(
                                'ordering::admin.status_change.bulk_override_note',
                            )
                            : undefined
                        ">
                    <input id="bulk-status-note" v-model="bulkStatusForm.reason" :class="inputClass" maxlength="255" />
                </FormField>
            </template>

        </form>
        <template #footer>
            <button type="submit" form="bulk-status-form" :class="primaryButton" :disabled="!canSubmitBulkStatus">
                {{ t('ordering::admin.status_change.submit') }}
            </button>
        </template>
    </Offcanvas>

    <!-- Orders table -->
    <DataTable v-model:selected="selected" :columns="columns" :rows="displayOrders" :extensions="extensions"
        :sort="sort" :list="list" :row-label="(order) => order.number" :row-url="orderUrl"
        :empty-text="t('ordering::admin.orders_index.no_orders')
            " @sort="
            (next) =>
                search(1, pagination.per_page, next)
        ">
        <template v-if="extensions.actions.length" #bulk>
            <OrderWorkDialog v-if="work.url" :url="work.url" :ids="selected" :labels="work.labels" :assignees="work.assignees" @saved="selected = []" />
            <ExtensionActions :actions="extensions.actions" :ids="selected" :selection-description="t('ordering::admin.orders_index.orders_current_page')">
                <template #action-status="{ action }">
                    <button v-if="bulkStatus" type="button" :class="secondaryButton" :disabled="bulkStatusForm.processing" data-extension-action="status" @click="openBulkStatus">
                        {{ action.label }}
                    </button>
                </template>
            </ExtensionActions>
        </template>
        <template #cell-number="{ row }">
            <span class="font-mono">
                {{ row.number }}
            </span>

            <div class="text-xs text-slate-400">
                {{ row.placed_at }}
            </div>

            <div class="text-xs" :class="ageClass(row)">
                {{ ageText(row.age_hours) }}

                <template v-if="row.source !== 'web'">
                    · {{ labels.source[row.source] ?? row.source }}
                </template>
            </div>
            <p v-if="row.assignee" class="mt-1 text-xs text-slate-600">{{ row.assignee }}</p>
            <div v-if="row.work_labels.length" class="mt-1 flex flex-wrap gap-1">
                <StatusBadge v-for="label in row.work_labels" :key="label" :label="label" tone="neutral" class="break-all" />
            </div>
        </template>

        <template #cell-customer="{ row }">
            {{ row.customer }}

            <div class="text-xs text-slate-400">
                {{ row.phone }}

                <template v-if="row.province">
                    · {{ row.province }}
                </template>
            </div>

            <div v-if="row.customerRisk || row.risks.length" class="mt-1 flex flex-wrap gap-1">
                <StatusBadge v-if="row.customerRisk" :label="row.customerRisk.label" :tone="row.customerRisk.tone" />

                <span v-for="risk in row.risks" :key="`${risk.source}:${risk.label}`" :title="risk.reason ?? undefined"
                    data-risk>
                    <StatusBadge :label="risk.label" :tone="riskTone(risk.level)" />
                </span>
            </div>
        </template>

        <template #cell-items="{ row }">
            <div v-for="item in row.items.slice(0, 2)" :key="item.sku" class="font-mono text-xs">
                {{ item.sku }} × {{ item.quantity }}
            </div>

            <div v-if="row.items.length > 2" class="text-xs text-slate-400">
                {{
                    t(
                        'ordering::admin.orders_index.items_products',
                        { items: row.items.length - 2 },
                    )
                }}
            </div>
        </template>

        <template #cell-total="{ row }">
            <MoneyText :amount="row.total" :currency="row.currency" />
        </template>

        <template #cell-stage="{ row }">
            <StatusBadge :label="labels.stage[row.stage] ?? row.stage
                " :tone="stageTone(row.stage)" />

            <div v-if="row.delivery_issue" class="mt-1 text-xs font-medium text-red-600" data-delivery-issue>
                {{
                    labels.delivery_issue[row.delivery_issue] ??
                    row.delivery_issue
                }}
            </div>

            <div v-else class="mt-1 text-xs text-slate-400">
                {{
                    labels.order_status[row.order_status] ??
                    row.order_status
                }}
            </div>
        </template>

        <template #cell-payment_status="{ row }">
            <StatusBadge :label="labels.payment_status[row.payment_status] ??
                row.payment_status
                " :tone="paymentStatusTone(row.payment_status)
                    " />

            <div class="mt-1 text-xs text-slate-400">
                {{
                    labels.payment_method[row.payment_method] ??
                    row.payment_method
                }}
            </div>
        </template>
    </DataTable>

    <!-- Pagination -->
    <Pagination :page="pagination" @change="search" @per-page-change="changePageSize" />
</template>
