<script setup lang="ts">
import { t } from '@admin/i18n';
import Combobox from '@admin/Components/Combobox.vue';
import ActivityTimeline from '@admin/Components/ActivityTimeline.vue';
import DataTable from '@admin/Components/DataTable.vue';
import Dialog from '@admin/Components/Dialog.vue';
import MoneyText from '@admin/Components/MoneyText.vue';
import ExtensionActions from '@admin/Components/Extensions/ExtensionActions.vue';
import ExtensionTabs from '@admin/Components/Extensions/ExtensionTabs.vue';
import FormField from '@admin/Components/FormField.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import PricingTrace from '../../Components/PricingTrace.vue';
import Select from '@admin/Components/Select.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { toast } from '@admin/toast';
import { useShortcut } from '@admin/useShortcut';
import {
    confirmAction,
    promptFields,
    type ConfirmField,
} from '@admin/confirm';
import { useAdminForm, useLeaveGuard } from '@admin/forms';
import { useMoney } from '@admin/money';
import {
    dangerButton,
    inputClass,
    primaryButton,
    secondaryButton,
} from '@admin/styles';
import type { ExtensionDetail } from '@admin/types';
import {
    Head,
    Link,
    router,
    useForm,
    usePage,
} from '@inertiajs/vue3';
import {
    computed,
    onBeforeUnmount,
    ref,
    watch,
} from 'vue';
import {
    customerRiskFlag,
    orderStatusTone,
    paymentStatusTone,
    riskTone,
    stageTone,
    type RiskSignal,
} from '../../statusTones';

/* --------------------------------------------------------------------------
 * Types
 * -------------------------------------------------------------------------- */

type Division = {
    code: string;
    name: string;
};

type PanelAction = {
    key: string;
    label: string;
    url: string;
    data?: Record<string, string | number | boolean>;
    fields?: ConfirmField[];
    confirm?: string;
    tone?: 'primary' | 'secondary' | 'danger';
    primary?: boolean;
};

type OrderLine = {
    id: number;
    cancelled_quantity: number;
    sku: string;
    name: string;
    variant_label: string;
    quantity: number;
    unit_amount: number;
    compare_at_amount: number | null;
    discount_amount: number;
    total_amount: number;
    tax_amount: number;
    options: Record<
        string,
        Record<string, string | number | boolean | null>
    >;
};

type OrderEvent = {
    type: string;
    kind: string;
    day: string;
    time: string;
    from: string | null;
    to: string | null;
    reason: string | null;
    source: string | null;
    actor: string | null;
    data: Record<string, unknown> | null;
    at: string;
    ts?: number;
};

type TimelineEntry = {
    ts: number;
    at: string;
    day: string;
    time: string;
    kind: string;
    title: string;
    detail: string | null;
    source: string | null;
};

type StatusChangeOption = {
    value: string;
    label: string;
    mode: 'normal' | 'forced' | null;
    permission: string | null;
    blocked: string | null;
    allowed: boolean;
    reasons: Array<{
        value: string;
        label: string;
    }>;
};

type StatusRow = {
    key: 'order' | 'payment' | 'fulfillment' | 'return';
    label: string;
    code: string;
    text: string;
};

type BadgeTone =
    | 'neutral'
    | 'info'
    | 'success'
    | 'warning'
    | 'danger';

/* --------------------------------------------------------------------------
 * Props
 * -------------------------------------------------------------------------- */

const props = defineProps<{
    baseUrl: string;
    listUrl: string;

    order: {
        id: number;
        number: string;
        orderStatus: string;
        paymentStatus: string;
        fulfillmentStatus: string;
        paymentMethod: string;
        customerStatus: {
            code: string;
            label: string;
        };
        amounts: {
            subtotal: number;
            discount: number;
            shipping: number;
            fees?: number;
            tax: number;
            total: number;
        };
        customer: {
            full_name: string;
            phone: string;
            email: string | null;
        };
        shippingAddress: Record<string, string>;
        shippingMethod: {
            label?: string;
            fee?: number;
        };
        note: string | null;
        placedAt: string;
        lines: OrderLine[];
        adjustments: Array<{
            type: string;
            code: string | null;
            label: string;
            amount: number;
        }>;
        fees: Array<{
            code: string;
            label: string;
            source: string;
            amount: number;
            tax_amount: number;
            order_line_id: number | null;
            refundable: boolean;
        }>;
        pricing: {
            list_amount: number;
            markdown: number;
            subtotal: number;
            promotion_discount: number;
            voucher_discount: number;
            other_discount: number;
            shipping: number;
            tax_included: number;
            total: number;
            promotions: Array<{
                promotion_id: number;
                name: string;
                code: string | null;
                voucher: boolean;
                amount: number;
                requested_amount?: number | null;
                displaced?: Array<{ promotion_id: number; name: string; amount: number }>;
            }>;
            price_lists: Array<{
                code: string;
                markdown: number;
            }>;
            line_traces: InstanceType<typeof PricingTrace>['$props']['lines'];
            skipped_promotions?: InstanceType<typeof PricingTrace>['$props']['skipped'];
        };
        events: OrderEvent[];
        lockVersion: number;
    };

    panels: Array<{
        title: string;
        rows: Array<{
            label: string;
            value: string;
        }>;
        link?: {
            label: string;
            url: string;
        };
        actions?: PanelAction[];
    }>;

    stage: string;
    deliveryIssue: string | null;

    statusCard: {
        rows: StatusRow[];
        actions: PanelAction[];
        change: {
            url: string;
            options: StatusChangeOption[];
        };
    };

    risks: RiskSignal[];

    customerHistory: {
        orders: number;
        delivered: number;
        returned_to_sender: number;
        cancelled: number;
        orders_url: string | null;
    };

    printUrl: string;
    timeline: TimelineEntry[];

    can: {
        confirm: boolean;
        cancel: boolean;
        cancel_lines: boolean;
        change_address: boolean;
        change_variant: boolean;
        note: boolean;
    };

    /** Tải khi mở hộp đổi size/màu: order_line_id → variant cùng sản phẩm đang bán (`available` null = không theo dõi tồn). */
    variantChoices?: Record<number, Array<{ variant_id: number; sku: string; label: string; available: number | null }>>;

    extensions: ExtensionDetail;

    labels: {
        order_status: Record<string, string>;
        payment_status: Record<string, string>;
        event_type: Record<string, string>;
        stage: Record<string, string>;
        delivery_issue: Record<string, string>;
        cancellation_reasons: Record<string, string>;
        customer_cancellation_reasons: Record<string, string>;
        status_reasons: Record<string, Record<string, string>>;
    };

    addressDirectory: {
        provinces: Division[];
        wards: Division[];
        wards_url: string;
    } | null;
}>();

/* --------------------------------------------------------------------------
 * Shared
 * -------------------------------------------------------------------------- */

const page = usePage();
const money = useMoney();

const url = computed(
    () => `${props.baseUrl}/${props.order.id}`,
);

const orderIds = computed(() => [props.order.id]);

/* --------------------------------------------------------------------------
 * Progress
 * -------------------------------------------------------------------------- */

const steps = [
    t('ordering::admin.orders_show.placed'),
    t('ordering::admin.orders_show.confirmed'),
    t('ordering::admin.orders_show.handed_carrier'),
    t('ordering::admin.orders_show.transit'),
    t('ordering::admin.orders_show.delivered'),
    t('ordering::admin.orders_show.completed'),
];

const stageSteps: Record<string, number> = {
    to_confirm: 1,
    awaiting_payment: 1,
    to_ship: 2,
    shipping: 3,
    issue: 3,
    delivered: 4,
    returns: 4,
    completed: 6,
};

const currentStep = computed(
    () => stageSteps[props.stage] ?? -1,
);

function progressClass(index: number): string {
    if (index < currentStep.value) {
        return 'bg-emerald-100 text-emerald-800';
    }

    if (index === currentStep.value) {
        return props.stage === 'issue'
            ? 'bg-red-100 font-medium text-red-700'
            : 'bg-indigo-600 font-medium text-white';
    }

    return 'bg-slate-100 text-slate-500';
}

/* --------------------------------------------------------------------------
 * Status tones
 * -------------------------------------------------------------------------- */

const fulfillmentTones: Record<string, BadgeTone> = {
    delivered: 'success',
    shipped: 'info',
    partially_shipped: 'info',
    allocated: 'warning',
    returned_to_sender: 'danger',
};

function statusRowTone(row: StatusRow): BadgeTone {
    switch (row.key) {
        case 'order':
            return orderStatusTone(row.code);

        case 'payment':
            return paymentStatusTone(row.code);

        case 'fulfillment':
            return fulfillmentTones[row.code] ?? 'neutral';

        case 'return':
            if (row.code === 'none') return 'neutral';

            return ['returned', 'partially_returned'].includes(
                row.code,
            )
                ? 'success'
                : 'warning';
    }
}

/* --------------------------------------------------------------------------
 * Actions
 * -------------------------------------------------------------------------- */

const actionPending = ref(false);

const nextAction = computed(
    () =>
        [
            ...props.statusCard.actions,
            ...props.panels.flatMap(
                (panel) => panel.actions ?? [],
            ),
        ].find((action) => action.primary) ?? null,
);

/** Thao tác của thẻ trạng thái, trừ bước tiếp theo đã có nút chính ở đầu trang (L112). */
const statusCardActions = computed(() => props.statusCard.actions.filter((action) => action !== nextAction.value));

function actionClass(action: PanelAction): string {
    switch (action.tone) {
        case 'primary':
            return primaryButton;

        case 'danger':
            return dangerButton;

        default:
            return secondaryButton;
    }
}

async function runAction(action: PanelAction): Promise<void> {
    if (actionPending.value) return;

    actionPending.value = true;

    try {
        let values: Record<string, string> = {};

        if (action.fields?.length) {
            const result = await promptFields({
                title: action.label,
                confirmLabel: action.label,
                tone:
                    action.tone === 'danger'
                        ? 'danger'
                        : 'primary',
                fields: action.fields,
            });

            if (result === false) return;

            values = result;
        } else if (action.confirm) {
            const confirmed = await confirmAction({
                title: action.confirm,
                confirmLabel: action.label,
                tone:
                    action.tone === 'danger'
                        ? 'danger'
                        : 'primary',
            });

            if (confirmed === false) return;
        }

        router.post(
            action.url,
            {
                ...(action.data ?? {}),
                ...values,
            },
            {
                preserveScroll: true,
                onFinish: () => {
                    actionPending.value = false;
                },
            },
        );
    } catch {
        actionPending.value = false;
        toast(t('ordering::admin.orders_show.action_failed'), 'error');
    }
}

/* --------------------------------------------------------------------------
 * Action errors
 * -------------------------------------------------------------------------- */

const actionErrorKeys = [
    'tracking_number',
    'service_code',
    'amount',
    'idempotency_key',
    'status',
    'order_id',
];

const actionErrors = computed(() => {
    const errors = page.props.errors as Record<
        string,
        string | string[]
    >;

    return actionErrorKeys.flatMap((key) => {
        const value = errors[key];

        if (!value) return [];

        return Array.isArray(value) ? value : [value];
    });
});

watch(actionErrors, (messages) => {
    for (const message of messages) {
        toast(message, 'error');
    }
});

/* --------------------------------------------------------------------------
 * Customer risk
 * -------------------------------------------------------------------------- */

const customerFlag = computed(() =>
    customerRiskFlag(props.customerHistory),
);

/* --------------------------------------------------------------------------
 * Status change
 * -------------------------------------------------------------------------- */

const statusForm = useForm({
    status: '',
    reason_code: '',
    reason: '',
});

const availableStatusOptions = computed(() =>
    props.statusCard.change.options.filter(
        (option) =>
            option.value !== props.order.orderStatus,
    ),
);

const statusOptions = computed(() =>
    availableStatusOptions.value.map((option) => ({
        value: option.value,
        label:
            option.mode === 'forced'
                ? t(
                    'ordering::admin.orders_show.label_out_sequence',
                    { label: option.label },
                )
                : option.label,
        disabled: !option.allowed,
    })),
);

const chosenStatus = computed(
    () =>
        availableStatusOptions.value.find(
            (option) => option.value === statusForm.status,
        ) ?? null,
);

const canChangeStatus = computed(() =>
    availableStatusOptions.value.some(
        (option) => option.allowed,
    ),
);

const blockedStatusOptions = computed(() =>
    availableStatusOptions.value.filter(
        (option) => !!option.blocked,
    ),
);

const canSubmitStatus = computed(() => {
    const option = chosenStatus.value;

    if (
        !option?.allowed ||
        !statusForm.reason_code ||
        statusForm.processing
    ) {
        return false;
    }

    if (
        option.mode === 'forced' &&
        !statusForm.reason.trim()
    ) {
        return false;
    }

    return true;
});

watch(
    () => statusForm.status,
    () => {
        statusForm.reason_code = '';
        statusForm.clearErrors(
            'status',
            'reason_code',
            'reason',
        );
    },
);

watch(
    () => props.order.orderStatus,
    () => {
        statusForm.resetAndClearErrors();
    },
);

function changeStatus(): void {
    if (!canSubmitStatus.value) return;

    statusForm.post(props.statusCard.change.url, {
        preserveScroll: true,
        onSuccess: () => {
            statusForm.resetAndClearErrors();
        },
    });
}

/* --------------------------------------------------------------------------
 * Address editing
 * -------------------------------------------------------------------------- */

const editingAddress = ref(false);

function addressData() {
    return {
        street_line:
            props.order.shippingAddress.street_line ?? '',
        ward_name:
            props.order.shippingAddress.ward_name ?? '',
        ward_code:
            props.order.shippingAddress.ward_code ?? '',
        province_name:
            props.order.shippingAddress.province_name ?? '',
        province_code:
            props.order.shippingAddress.province_code ?? '',
        reason: '',
        lock_version: props.order.lockVersion,
    };
}

const {
    form: addressForm,
    save: submitAddress,
} = useAdminForm(addressData(), {
    leaveGuard: false,
    lockVersion: () => props.order.lockVersion,
});

const wards = ref<Division[]>(
    props.addressDirectory?.wards ?? [],
);

const wardsError = ref(false);
const wardsLoading = ref(false);

let wardsController: AbortController | null = null;
let wardsRequestId = 0;

const provinceOptions = computed(() =>
    (props.addressDirectory?.provinces ?? []).map(
        (province) => ({
            value: province.code,
            label: province.name,
        }),
    ),
);

const wardOptions = computed(() =>
    wards.value.map((ward) => ({
        value: ward.code,
        label: ward.name,
    })),
);

function abortWardsRequest(): void {
    wardsController?.abort();
    wardsController = null;
    wardsRequestId++;
    wardsLoading.value = false;
}

watch(editingAddress, (open) => {
    if (!open) {
        abortWardsRequest();
        return;
    }

    addressForm.defaults(addressData());
    addressForm.reset();
    addressForm.clearErrors();

    wards.value = props.addressDirectory?.wards ?? [];
    wardsError.value = false;
});

async function loadWards(): Promise<void> {
    abortWardsRequest();

    addressForm.ward_code = '';
    addressForm.ward_name = '';
    wards.value = [];
    wardsError.value = false;

    const directory = props.addressDirectory;
    const provinceCode = addressForm.province_code;

    if (!directory || !provinceCode) return;

    const controller = new AbortController();
    const requestId = ++wardsRequestId;

    wardsController = controller;
    wardsLoading.value = true;

    try {
        const response = await fetch(
            `${directory.wards_url}/${encodeURIComponent(
                provinceCode,
            )}/wards`,
            {
                headers: {
                    Accept: 'application/json',
                },
                signal: controller.signal,
            },
        );

        if (!response.ok) {
            throw new Error(
                `HTTP ${response.status}`,
            );
        }

        const result = (await response.json()) as {
            data?: Division[];
        };

        if (
            controller.signal.aborted ||
            requestId !== wardsRequestId
        ) {
            return;
        }

        if (!Array.isArray(result.data)) {
            throw new Error('Invalid wards response');
        }

        wards.value = result.data;
    } catch {
        if (
            !controller.signal.aborted &&
            requestId === wardsRequestId
        ) {
            wardsError.value = true;
        }
    } finally {
        if (requestId === wardsRequestId) {
            wardsLoading.value = false;
            wardsController = null;
        }
    }
}

function saveAddress(): void {
    if (addressForm.processing || wardsLoading.value) {
        return;
    }

    submitAddress(
        'put',
        `${url.value}/shipping-address`,
        {
            preserveScroll: true,
            onSuccess: () => {
                editingAddress.value = false;
            },
        },
    );
}

function closeAddress(): void {
    if (addressForm.processing) return;

    editingAddress.value = false;
    addressForm.clearErrors();
}

/* --------------------------------------------------------------------------
 * Partial cancellation
 * -------------------------------------------------------------------------- */

const cancellingLines = ref(false);

function cancelLinesData() {
    return {
        lines: Object.fromEntries(
            props.order.lines.map((line) => [
                line.id,
                0,
            ]),
        ) as Record<number, number>,
        reason: '',
        cause: 'shop',
        lock_version: props.order.lockVersion,
    };
}

const {
    form: cancelLinesForm,
    save: submitCancelLines,
} = useAdminForm(cancelLinesData(), {
    leaveGuard: false,
    lockVersion: () => props.order.lockVersion,
});

const causeOptions = [
    {
        value: 'shop',
        label: t(
            'ordering::admin.orders_show.store_error_out_stock_wrong',
        ),
    },
    {
        value: 'customer',
        label: t(
            'ordering::admin.orders_show.customer_asked_remove_items',
        ),
    },
];

const remainingQuantities = computed(() =>
    new Map(
        props.order.lines.map((line) => [
            line.id,
            Math.max(
                0,
                line.quantity - line.cancelled_quantity,
            ),
        ]),
    ),
);

const cancelTotal = computed(() =>
    Object.values(cancelLinesForm.lines).reduce(
        (sum, quantity) =>
            sum + Number(quantity || 0),
        0,
    ),
);

const validCancelQuantities = computed(() =>
    Object.entries(cancelLinesForm.lines).every(
        ([id, quantity]) => {
            const value = Number(quantity);
            const maximum = remainingQuantities.value.get(
                Number(id),
            );

            return (
                maximum !== undefined &&
                Number.isInteger(value) &&
                value >= 0 &&
                value <= maximum
            );
        },
    ),
);

const canSubmitCancelLines = computed(
    () =>
        !cancelLinesForm.processing &&
        cancelTotal.value > 0 &&
        validCancelQuantities.value &&
        !!cancelLinesForm.reason.trim(),
);

watch(cancellingLines, (open) => {
    if (!open) return;

    cancelLinesForm.defaults(cancelLinesData());
    cancelLinesForm.reset();
    cancelLinesForm.clearErrors();
});

function cancelLines(): void {
    if (!canSubmitCancelLines.value) return;

    submitCancelLines(
        'post',
        `${url.value}/cancel-lines`,
        {
            preserveScroll: true,
            onSuccess: () => {
                cancellingLines.value = false;
            },
        },
    );
}

function closeCancelLines(): void {
    if (cancelLinesForm.processing) return;

    cancellingLines.value = false;
    cancelLinesForm.clearErrors();
}

const lineColumns = computed(() => [
    {
        key: 'name',
        label: t('ordering::admin.orders_show.products'),
    },
    {
        key: 'quantity',
        label: 'SL',
    },
    ...(cancellingLines.value
        ? [
            {
                key: 'cancel',
                label: t(
                    'ordering::admin.orders_show.cancel',
                ),
            },
        ]
        : []),
    {
        key: 'unit_amount',
        label: t(
            'ordering::admin.orders_show.unit_price',
        ),
    },
    {
        key: 'discount_amount',
        label: t(
            'ordering::admin.orders_show.reduce',
        ),
    },
    {
        key: 'total_amount',
        label: t(
            'ordering::admin.orders_show.amount',
        ),
        align: 'right' as const,
    },
]);

/* --------------------------------------------------------------------------
 * Change size/colour (L41)
 * -------------------------------------------------------------------------- */

const variantLine = ref<OrderLine | null>(null);
const variantDialogOpen = ref(false);
const loadingVariantChoices = ref(false);

const {
    form: variantForm,
    save: submitVariantChange,
} = useAdminForm({ line_id: 0, variant_id: 0, quantity: 1, reason: '', lock_version: props.order.lockVersion }, {
    leaveGuard: false,
    lockVersion: () => props.order.lockVersion,
});

const lineVariantChoices = computed(() =>
    variantLine.value ? (props.variantChoices?.[variantLine.value.id] ?? []) : [],
);

const variantOptions = computed(() =>
    lineVariantChoices.value.map((choice) => ({
        value: choice.variant_id,
        label: `${choice.label || choice.sku} · ${choice.sku} · ${choice.available === null
            ? t('ordering::admin.orders_show.change_variant_in_stock')
            : choice.available > 0
                ? t('ordering::admin.orders_show.change_variant_available', { count: choice.available })
                : t('ordering::admin.orders_show.change_variant_out_of_stock')}`,
        disabled: choice.available !== null && choice.available < variantForm.quantity,
    })),
);

const canSubmitVariantChange = computed(
    () =>
        !variantForm.processing &&
        variantForm.variant_id > 0 &&
        Number.isInteger(variantForm.quantity) &&
        variantForm.quantity >= 1 &&
        variantForm.quantity <= (variantLine.value?.quantity ?? 0) &&
        !!variantForm.reason.trim(),
);

function openVariantChange(line: OrderLine): void {
    variantLine.value = line;
    variantForm.defaults({ line_id: line.id, variant_id: 0, quantity: line.quantity, reason: '', lock_version: props.order.lockVersion });
    variantForm.reset();
    variantForm.clearErrors();
    variantDialogOpen.value = true;
    loadingVariantChoices.value = true;
    router.reload({
        only: ['variantChoices'],
        onFinish: () => {
            loadingVariantChoices.value = false;
        },
    });
}

/** Lịch sử: "SKU cũ (nhãn) → SKU mới (nhãn) × số lượng". */
function variantChangeText(data: Record<string, unknown>): string {
    const side = (value: unknown): string => {
        const variant = (value ?? {}) as { sku?: string; label?: string };

        return variant.label ? `${variant.sku} (${variant.label})` : String(variant.sku ?? '');
    };

    return `${side(data.from)} → ${side(data.to)} × ${String(data.quantity ?? '')}`;
}

function changeVariant(): void {
    if (!canSubmitVariantChange.value) return;

    submitVariantChange('post', `${url.value}/change-variant`, {
        preserveScroll: true,
        onSuccess: () => {
            variantDialogOpen.value = false;
        },
    });
}

/* --------------------------------------------------------------------------
 * Leave guard
 * -------------------------------------------------------------------------- */

useLeaveGuard(
    () =>
        (editingAddress.value && addressForm.isDirty) ||
        (cancellingLines.value &&
            cancelLinesForm.isDirty),
);

onBeforeUnmount(() => {
    abortWardsRequest();
});

/* --------------------------------------------------------------------------
 * Timeline
 * -------------------------------------------------------------------------- */

function eventReasonLabel(
    event: OrderEvent,
): string | null {
    const code = event.data?.reason_code;

    if (
        !event.to ||
        typeof code !== 'string' ||
        ![
            'status_changed',
            'status_overridden',
        ].includes(event.type)
    ) {
        return null;
    }

    if (event.to === 'cancelled') {
        const reasons =
            event.source === 'customer'
                ? props.labels.customer_cancellation_reasons
                : props.labels.cancellation_reasons;

        return reasons[code] ?? code;
    }

    return (
        props.labels.status_reasons[event.to]?.[code] ??
        code
    );
}

/** Lịch sử đơn: sự kiện của đơn + mục do module khác góp (thanh toán, vận đơn…), lọc theo loại trên ActivityTimeline. */
const history = computed(() => [
    ...props.order.events.map((event, index) => {
        const reasonLabel = eventReasonLabel(event);
        const note = reasonLabel ? event.reason?.replace(/^(staff_changed|staff_completed|override): /, '') : event.reason;

        return {
            key: `order-${index}`, source: 'order' as const, kind: event.kind, ts: event.ts ?? 0, day: event.day, time: event.time,
            event, reasonLabel, note: note === reasonLabel ? null : note,
        };
    }),
    ...props.timeline.map((entry, index) => ({ key: `module-${index}`, source: 'module' as const, kind: entry.kind, ts: entry.ts, day: entry.day, time: entry.time, entry })),
]);

const historyKinds = [
    { key: 'status', label: t('ordering::admin.orders_show.history_kinds.status'), tone: 'indigo' as const },
    { key: 'payment', label: t('ordering::admin.orders_show.history_kinds.payment'), tone: 'emerald' as const },
    { key: 'shipping', label: t('ordering::admin.orders_show.history_kinds.shipping'), tone: 'amber' as const },
    { key: 'note', label: t('ordering::admin.orders_show.history_kinds.note'), tone: 'sky' as const },
    { key: 'other', label: t('ordering::admin.orders_show.history_kinds.other'), tone: 'slate' as const },
];

function statusLabel(status: string): string {
    return (
        props.labels.order_status[status] ??
        props.labels.payment_status[status] ??
        status
    );
}

/* --------------------------------------------------------------------------
 * Notes
 * -------------------------------------------------------------------------- */

const noteInput = ref<HTMLInputElement | null>(null);

// Phím tắt của trang đơn (bảng "Phím tắt" — phím ?): bước tiếp theo luôn hỏi lại trước khi chạy.
useShortcut('mod+enter', () => {
    const action = nextAction.value;
    if (!action || actionPending.value) return;
    runAction(action.fields?.length || action.confirm ? action : { ...action, confirm: t('ordering::admin.orders_show.shortcut_confirm_next', { action: action.label }) });
}, { label: t('ordering::admin.orders_show.shortcut_next_action') });
useShortcut('n', () => noteInput.value?.focus(), { label: t('ordering::admin.orders_show.shortcut_note') });
useShortcut('p', () => window.open(props.printUrl, '_blank', 'noopener'), { label: t('ordering::admin.orders_show.print_packing_slip') });

const noteForm = useForm({
    note: '',
});

const canSubmitNote = computed(
    () =>
        !noteForm.processing &&
        !!noteForm.note.trim(),
);

function addNote(): void {
    if (!canSubmitNote.value) return;

    noteForm.post(`${url.value}/notes`, {
        preserveScroll: true,
        onSuccess: () => {
            noteForm.resetAndClearErrors();
        },
    });
}
</script>

<template>

    <Head :title="t('ordering::admin.orders_show.order_number', {
        number: order.number,
    })
        " />

    <PageHeader :back-url="listUrl" :title="t('ordering::admin.orders_show.order_number', { number: order.number })"
        :subtitle="`${order.placedAt} · ${order.customerStatus.label}`">
        <template #badges>
            <StatusBadge :label="labels.stage[stage] ?? stage" :tone="stageTone(stage)" />
            <StatusBadge :label="labels.payment_status[order.paymentStatus] ?? order.paymentStatus" :tone="paymentStatusTone(order.paymentStatus)" />
            <span v-if="stage === 'to_confirm' && customerFlag" data-confirm-risk>
                <StatusBadge :label="customerFlag.label" :tone="customerFlag.tone" />
            </span>
            <span v-for="risk in risks" :key="`${risk.source}:${risk.label}`" :title="risk.reason ?? undefined" data-risk>
                <StatusBadge :label="risk.label" :tone="riskTone(risk.level)" />
            </span>
        </template>

        <a :href="printUrl" target="_blank" rel="noopener" :class="secondaryButton">
            {{ t('ordering::admin.orders_show.print_packing_slip') }}
        </a>

        <button v-if="nextAction" type="button" :class="primaryButton" :disabled="actionPending" data-next-action
            @click="runAction(nextAction)">
            {{ nextAction.label }}
        </button>

        <button v-if="can.cancel_lines && !cancellingLines" type="button" :class="secondaryButton"
            @click="cancellingLines = true">
            {{
                t(
                    'ordering::admin.orders_show.partial_cancellation',
                )
            }}
        </button>

        <ExtensionActions :actions="extensions.actions" :ids="orderIds" />
    </PageHeader>

    <!-- Progress -->
    <ol v-if="currentStep >= 0" class="mb-4 flex flex-wrap items-center gap-x-1 gap-y-2 text-xs" :aria-label="t('ordering::admin.orders_show.order_progress')
        ">
        <li v-for="(step, index) in steps" :key="index" class="flex items-center gap-1">
            <span class="rounded-full px-2.5 py-1" :class="progressClass(index)" :aria-current="index === currentStep
                    ? 'step'
                    : undefined
                ">
                {{
                    index === currentStep &&
                        stage === 'issue'
                        ? (
                            labels.delivery_issue[
                            deliveryIssue ?? ''
                            ] ??
                            labels.stage.issue
                        )
                        : step
                }}
            </span>

            <span v-if="index < steps.length - 1" class="text-slate-300" aria-hidden="true">
                ›
            </span>
        </li>
    </ol>

    <!-- Điện thoại: hai cột thành một dòng thẻ phẳng (`contents`), thẻ Trạng thái đơn và Khách hàng lên đầu. -->
    <div class="grid gap-4 lg:grid-cols-3 lg:gap-6">
        <!-- Main content -->
        <div class="max-lg:contents lg:col-span-2 lg:space-y-6" data-grid-contents>
            <!-- Order lines -->
            <section class="rounded-lg border border-slate-200 bg-white">
                <DataTable :columns="lineColumns" :rows="order.lines" :row-key="(line) => line.id" bare>
                    <template #cell-name="{ row }">
                        {{ row.name }}

                        <div class="font-mono text-xs text-slate-400">
                            {{ row.sku }}

                            <template v-if="row.variant_label">
                                · {{ row.variant_label }}
                            </template>
                        </div>

                        <template v-for="(values, plugin) in row.options" :key="plugin">
                            <div v-for="(value, field) in values" :key="field" class="text-xs text-amber-700">
                                {{ field }}: {{ value }}
                            </div>
                        </template>

                        <button v-if="can.change_variant && row.quantity > 0" type="button"
                            class="mt-1 text-xs text-indigo-600 hover:underline" :data-change-variant="row.id"
                            @click="openVariantChange(row)">
                            {{ t('ordering::admin.orders_show.change_variant') }}
                        </button>
                    </template>

                    <template #cell-quantity="{ row }">
                        {{ row.quantity }}

                        <div v-if="row.cancelled_quantity" class="text-xs text-red-600">
                            {{
                                t(
                                    'ordering::admin.orders_show.cancelled_cancelled_quantity',
                                    {
                                        cancelled_quantity:
                                            row.cancelled_quantity,
                                    },
                                )
                            }}
                        </div>
                    </template>

                    <template #cell-cancel="{ row }">
                        <input v-model.number="cancelLinesForm.lines[row.id]
                            " type="number" min="0" step="1" :max="remainingQuantities.get(
                                row.id,
                            ) ?? 0
                                " :class="[inputClass, 'w-20']" :aria-label="t(
                                'ordering::admin.orders_show.quantity_cancel_sku',
                                { sku: row.sku },
                            )
                                " />
                    </template>

                    <template #cell-unit_amount="{ row }">
                        <MoneyText :amount="row.unit_amount" />

                        <div v-if="row.compare_at_amount" class="text-xs text-slate-400 line-through">
                            <MoneyText :amount="row.compare_at_amount" />
                        </div>
                    </template>

                    <template #cell-discount_amount="{ row }">
                        <MoneyText v-if="row.discount_amount" :amount="-row.discount_amount" />

                        <template v-else>—</template>
                    </template>

                    <template #cell-total_amount="{ row }">
                        <MoneyText :amount="row.total_amount" />
                    </template>
                </DataTable>

                <!-- Partial cancellation -->
                <form v-if="cancellingLines"
                    class="flex flex-wrap items-end gap-3 border-t border-slate-100 bg-red-50/40 p-4 text-sm"
                    @submit.prevent="cancelLines">
                    <FormField :label="t(
                        'ordering::admin.orders_show.cause',
                    )
                        " :error="cancelLinesForm.errors.cause
                            " class="min-w-56">
                        <Select v-model="cancelLinesForm.cause" :options="causeOptions" />
                    </FormField>

                    <FormField :label="t(
                        'ordering::admin.orders_show.reason_partial_cancellation',
                    )
                        " :error="cancelLinesForm.errors.reason
                            " class="min-w-64 flex-1" required>
                        <input v-model="cancelLinesForm.reason
                            " :class="inputClass" maxlength="255" required :placeholder="t(
                                'ordering::admin.orders_show.size_m_out_stock',
                            )
                                " />
                    </FormField>

                    <button type="submit" :class="dangerButton" :disabled="!canSubmitCancelLines
                        ">
                        {{
                            t(
                                'ordering::admin.orders_show.cancel_cancel_total_items',
                                {
                                    cancel_total:
                                        cancelTotal,
                                },
                            )
                        }}
                    </button>

                    <button type="button" :class="secondaryButton" :disabled="cancelLinesForm.processing
                        " @click="closeCancelLines">
                        {{
                            t(
                                'ordering::admin.orders_show.never_mind',
                            )
                        }}
                    </button>

                    <p v-if="!validCancelQuantities" class="w-full text-xs text-red-600">
                        {{ t('ordering::admin.orders_show.cancel_quantity_invalid') }}
                    </p>

                    <p class="w-full text-xs text-slate-500">
                        {{
                            t(
                                'ordering::admin.orders_show.cancelled_amount_cod_reduces_amount',
                            )
                        }}

                        <template v-if="
                            cancelLinesForm.cause ===
                            'customer'
                        ">
                            {{
                                t(
                                    'ordering::admin.orders_show.customer_removed_items_promotions_remaining',
                                )
                            }}
                        </template>

                        <template v-else>
                            {{
                                t(
                                    'ordering::admin.orders_show.store_error_customer_keeps_their',
                                )
                            }}
                        </template>
                    </p>
                </form>

                <!-- Pricing -->
                <dl class="space-y-1 border-t border-slate-100 p-4 text-sm">
                    <div class="flex justify-between gap-3 text-slate-600">
                        <dt>
                            {{
                                t(
                                    'ordering::admin.orders_show.list_price',
                                )
                            }}
                        </dt>
                        <dd>
                            {{
                                money(
                                    order.pricing.list_amount,
                                )
                            }}
                        </dd>
                    </div>

                    <div v-if="order.pricing.markdown" class="flex justify-between gap-3 text-slate-600">
                        <dt>
                            {{
                                t(
                                    'ordering::admin.orders_show.sale_discount',
                                )
                            }}

                            <span v-if="
                                order.pricing.price_lists
                                    .length
                            " class="font-mono text-xs">
                                ({{
                                    order.pricing.price_lists
                                        .map(
                                            (list) =>
                                                list.code,
                                        )
                                        .join(', ')
                                }})
                            </span>
                        </dt>

                        <dd>
                            -{{
                                money(
                                    order.pricing.markdown,
                                )
                            }}
                        </dd>
                    </div>

                    <div class="flex justify-between gap-3">
                        <dt>
                            {{
                                t(
                                    'ordering::admin.orders_show.subtotal',
                                )
                            }}
                        </dt>
                        <dd>
                            {{
                                money(
                                    order.pricing.subtotal,
                                )
                            }}
                        </dd>
                    </div>

                    <div v-for="promotion in order.pricing.promotions" :key="promotion.promotion_id"
                        class="flex justify-between gap-3 text-slate-600">
                        <dt>
                            {{
                                promotion.voucher
                                    ? t(
                                        'ordering::admin.orders_show.discount_code',
                                    )
                                    : t(
                                        'ordering::admin.orders_show.promotion',
                                    )
                            }}:
                            {{ promotion.name }}

                            <span v-if="promotion.code" class="font-mono">
                                ({{ promotion.code }})
                            </span>
                        </dt>

                        <dd>
                            -{{ money(promotion.amount) }}
                        </dd>
                    </div>

                    <div v-if="
                        order.pricing.other_discount
                    " class="flex justify-between gap-3 text-slate-600">
                        <dt>
                            {{
                                t(
                                    'ordering::admin.orders_show.other_discount',
                                )
                            }}
                        </dt>

                        <dd>
                            -{{
                                money(
                                    order.pricing.other_discount,
                                )
                            }}
                        </dd>
                    </div>

                    <div class="flex justify-between gap-3">
                        <dt>
                            {{
                                t(
                                    'ordering::admin.orders_show.shipping_fee_label',
                                    {
                                        label:
                                            order.shippingMethod
                                                .label,
                                    },
                                )
                            }}
                        </dt>

                        <dd>
                            {{
                                money(
                                    order.amounts.shipping,
                                )
                            }}
                        </dd>
                    </div>

                    <div
                        v-for="(fee, index) in order.fees"
                        :key="`fee-${index}`"
                        class="flex justify-between gap-3"
                        data-order-fee
                    >
                        <dt>{{ fee.label }}</dt>

                        <dd>{{ money(fee.amount) }}</dd>
                    </div>

                    <div class="flex justify-between gap-3 font-semibold">
                        <dt>
                            {{
                                t(
                                    'ordering::admin.orders_show.total',
                                )
                            }}
                        </dt>

                        <dd>
                            {{
                                money(
                                    order.amounts.total,
                                )
                            }}
                        </dd>
                    </div>

                    <div class="flex justify-between gap-3 text-xs text-slate-500">
                        <dt>
                            {{
                                t(
                                    'ordering::admin.orders_show.which_vat',
                                )
                            }}
                        </dt>

                        <dd>
                            {{
                                money(
                                    order.amounts.tax,
                                )
                            }}
                        </dd>
                    </div>
                </dl>

                <PricingTrace :lines="order.pricing.line_traces ?? []" :promotions="order.pricing.promotions" :skipped="order.pricing.skipped_promotions ?? []" />

                <!-- Adjustments -->
                <details v-if="order.adjustments.length"
                    class="border-t border-slate-100 px-4 py-2 text-xs text-slate-600">
                    <summary class="cursor-pointer">
                        {{
                            t(
                                'ordering::admin.orders_show.adjustment_history_count',
                                {
                                    count:
                                        order.adjustments.length,
                                },
                            )
                        }}
                    </summary>

                    <div v-for="(adjustment, index) in order.adjustments" :key="index"
                        class="mt-1 flex justify-between gap-3">
                        <span>
                            {{ adjustment.label }}

                            <span v-if="adjustment.code" class="font-mono">
                                ({{ adjustment.code }})
                            </span>
                        </span>

                        <span>
                            {{
                                money(
                                    adjustment.amount,
                                )
                            }}
                        </span>
                    </div>
                </details>
            </section>

            <!-- Plugin tabs -->
            <ExtensionTabs :tabs="extensions.tabs" />

            <!-- Timeline -->
            <section class="rounded-lg border border-slate-200 bg-white p-4" data-order-history>
                <h2 class="mb-3 font-semibold">{{ t('ordering::admin.orders_show.history') }}</h2>

                <!-- Internal note -->
                <form v-if="can.note" class="mb-4 flex gap-2" @submit.prevent="addNote">
                    <input ref="noteInput" v-model="noteForm.note" :class="inputClass" :placeholder="t('ordering::admin.orders_show.internal_note')" :aria-label="t('ordering::admin.orders_show.internal_note')" maxlength="2000" />
                    <button type="submit" :class="secondaryButton" :disabled="!canSubmitNote">{{ t('ordering::admin.orders_show.add') }}</button>
                </form>
                <p v-if="noteForm.errors.note" class="-mt-3 mb-4 text-xs text-red-600">{{ noteForm.errors.note }}</p>

                <ActivityTimeline :items="history" :kinds="historyKinds" :label="t('ordering::admin.orders_show.history')">
                    <template #item="{ item }">
                        <template v-if="item.source === 'order'">
                            <span class="font-medium">{{ labels.event_type[item.event.type] ?? item.event.type }}</span>
                            <span v-if="item.event.to"> → {{ statusLabel(item.event.to) }}</span>
                            <span v-if="item.reasonLabel" class="text-slate-700"> · {{ item.reasonLabel }}</span>
                            <span v-if="item.note" class="text-slate-500"> ({{ item.note }})</span>
                            <span v-if="item.event.actor || item.event.source" class="text-xs text-slate-400"> · {{ item.event.actor ?? item.event.source }}</span>
                            <p v-if="item.event.type === 'note' && item.event.data" class="mt-0.5 whitespace-pre-line text-slate-700">{{ item.event.data.note }}</p>
                            <p v-if="item.event.type === 'line_variant_changed' && item.event.data" class="mt-0.5 font-mono text-xs text-slate-600" data-variant-change-history>
                                {{ variantChangeText(item.event.data) }}
                            </p>
                        </template>
                        <template v-else>
                            <span class="font-medium">{{ item.entry.title }}</span>
                            <span v-if="item.entry.detail" class="text-slate-500"> ({{ item.entry.detail }})</span>
                            <span v-if="item.entry.source" class="text-xs text-slate-400"> · {{ item.entry.source }}</span>
                        </template>
                    </template>
                </ActivityTimeline>
            </section>
        </div>

        <!-- Sidebar -->
        <aside class="max-lg:contents lg:space-y-4" data-grid-contents>
            <!-- Status card -->
            <section class="rounded-lg border border-slate-200 bg-white p-4 text-sm max-lg:order-first" data-status-card>
                <h2 class="mb-2 font-semibold">
                    {{
                        t(
                            'ordering::admin.orders_show.order_status',
                        )
                    }}
                </h2>

                <dl class="space-y-1.5">
                    <div v-for="row in statusCard.rows" :key="row.key" class="flex items-center justify-between gap-3">
                        <dt class="text-slate-500">
                            {{ row.label }}
                        </dt>

                        <dd>
                            <StatusBadge :label="row.text" :tone="statusRowTone(row)
                                " />
                        </dd>
                    </div>
                </dl>

                <div v-if="statusCardActions.length" class="mt-3 flex flex-wrap gap-2 border-t border-slate-100 pt-3">
                    <button v-for="action in statusCardActions" :key="action.key" type="button" :class="[
                        actionClass(action),
                        '!px-2.5 !py-1 text-xs',
                    ]" :disabled="actionPending" :data-status-action="action.key" @click="runAction(action)">
                        {{ action.label }}
                    </button>
                </div>

                <!-- Status change -->
                <form v-if="canChangeStatus" class="mt-3 space-y-2 border-t border-slate-100 pt-3" data-status-change
                    @submit.prevent="changeStatus">
                    <FormField :label="t(
                        'ordering::admin.orders_show.change_order_status',
                    )
                        " :error="statusForm.errors.status
                            ">
                        <Select v-model="statusForm.status" :options="statusOptions" :empty-label="t(
                            'ordering::admin.orders_show.choose_status',
                        )
                            " :aria-label="t(
                                'ordering::admin.orders_show.new_status',
                            )
                                " />
                    </FormField>

                    <p v-if="
                        chosenStatus?.mode ===
                        'forced'
                    " class="rounded bg-amber-50 p-2 text-xs text-amber-800">
                        {{
                            t(
                                'ordering::admin.orders_show.out_sequence_skips_intermediate_steps',
                            )
                        }}

                        <template v-if="
                            chosenStatus.value ===
                            'completed'
                        ">
                            {{
                                t(
                                    'ordering::admin.orders_show.goods_treated_delivered_outside_system',
                                )
                            }}
                        </template>
                    </p>

                    <template v-if="chosenStatus?.allowed">
                        <FormField :label="t(
                            'ordering::admin.status_change.reason',
                        )
                            " :error="statusForm.errors.reason_code
                                ">
                            <Select v-model="statusForm.reason_code
                                " :options="chosenStatus.reasons
                                    " :empty-label="t(
                                    'ordering::admin.status_change.choose_reason',
                                )
                                    " :aria-label="t(
                                    'ordering::admin.status_change.reason',
                                )
                                    " />
                        </FormField>

                        <FormField for="order-status-note" :label="t('ordering::admin.status_change.note')" :error="statusForm.errors.reason"
                            :required="chosenStatus.mode === 'forced'">
                            <input id="order-status-note" v-model="statusForm.reason
                                " :class="inputClass" maxlength="255" :required="chosenStatus.mode ===
                                    'forced'
                                    " />
                        </FormField>
                    </template>

                    <button type="submit" :class="primaryButton" :disabled="!canSubmitStatus">
                        {{
                            t(
                                'ordering::admin.status_change.submit',
                            )
                        }}
                    </button>
                </form>

                <!-- Blocked transitions -->
                <ul v-if="
                    blockedStatusOptions.length
                " class="mt-2 space-y-0.5 text-xs text-slate-400">
                    <li v-for="option in blockedStatusOptions" :key="option.value">
                        {{ option.label }}:
                        {{ option.blocked }}
                    </li>
                </ul>
            </section>

            <!-- Customer -->
            <section class="rounded-lg border border-slate-200 bg-white p-4 text-sm max-lg:order-first" data-customer-card>
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h2 class="font-semibold">
                        {{
                            t(
                                'ordering::admin.orders_show.customers',
                            )
                        }}
                    </h2>

                    <StatusBadge v-if="customerFlag" :label="customerFlag.label" :tone="customerFlag.tone" />
                </div>

                <p>
                    {{ order.customer.full_name }}
                </p>

                <p class="text-slate-600">
                    {{ order.customer.phone }}
                </p>

                <p v-if="order.customer.email" class="text-slate-600">
                    {{ order.customer.email }}
                </p>

                <dl class="mt-2 grid grid-cols-4 gap-1 rounded bg-slate-50 p-2 text-center text-xs" :aria-label="t(
                    'ordering::admin.orders_show.delivery_history_phone_number',
                )
                    ">
                    <div>
                        <dt class="text-slate-500">
                            {{
                                t(
                                    'ordering::admin.orders_show.previous_orders',
                                )
                            }}
                        </dt>
                        <dd class="font-semibold">
                            {{ customerHistory.orders }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-slate-500">
                            {{
                                t(
                                    'ordering::admin.orders_show.received',
                                )
                            }}
                        </dt>
                        <dd class="font-semibold text-emerald-700">
                            {{ customerHistory.delivered }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-slate-500">
                            {{
                                t(
                                    'ordering::admin.orders_show.returned_sender',
                                )
                            }}
                        </dt>
                        <dd class="font-semibold" :class="customerHistory.returned_to_sender
                                ? 'text-red-600'
                                : ''
                            ">
                            {{
                                customerHistory.returned_to_sender
                            }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-slate-500">
                            {{
                                t(
                                    'ordering::admin.orders_show.cancelled',
                                )
                            }}
                        </dt>
                        <dd class="font-semibold">
                            {{ customerHistory.cancelled }}
                        </dd>
                    </div>
                </dl>

                <Link v-if="
                    customerHistory.orders &&
                    customerHistory.orders_url
                " :href="customerHistory.orders_url
                        " class="mt-1 inline-block text-xs text-indigo-600 hover:underline">
                    {{
                        t(
                            'ordering::admin.orders_show.view_phone_number_s_orders',
                        )
                    }}
                </Link>

                <p v-if="order.note" class="mt-2 rounded bg-amber-50 p-2">
                    {{
                        t(
                            'ordering::admin.orders_show.customer_note_note',
                            { note: order.note },
                        )
                    }}
                </p>
            </section>

            <!-- Shipping address -->
            <section class="rounded-lg border border-slate-200 bg-white p-4 text-sm">
                <div class="mb-2 flex items-center justify-between">
                    <h2 class="font-semibold">
                        {{
                            t(
                                'ordering::admin.orders_show.deliver',
                            )
                        }}
                    </h2>

                    <button v-if="
                        can.change_address &&
                        !editingAddress
                    " id="order-edit-address" type="button" class="text-xs text-indigo-600 hover:underline" @click="
                            editingAddress = true
                            ">
                        {{
                            t(
                                'ordering::admin.orders_show.edit',
                            )
                        }}
                    </button>
                </div>

                <template v-if="!editingAddress">
                    <p>
                        {{
                            order.shippingAddress.street_line
                        }}
                    </p>

                    <p class="text-slate-600">
                        {{
                            order.shippingAddress.ward_name
                        }},
                        {{
                            order.shippingAddress.province_name
                        }}
                    </p>
                </template>

                <form v-else class="space-y-2" @submit.prevent="saveAddress">
                    <FormField for="order-street-line" :label="t(
                        'ordering::admin.orders_show.house_number_street',
                    )
                        " :error="addressForm.errors.street_line
                            " required>
                        <input id="order-street-line" v-model="addressForm.street_line
                            " :class="inputClass" />
                    </FormField>

                    <template v-if="addressDirectory">
                        <FormField for="order-province" :label="t(
                            'ordering::admin.orders_show.province_city',
                        )
                            " :error="addressForm.errors.province_code
                                " required>
                            <Combobox id="order-province" v-model="addressForm.province_code
                                " :options="provinceOptions
                                    " :placeholder="t(
                                    'ordering::admin.orders_show.type_search_provinces_cities',
                                )
                                    " @select="loadWards" />
                        </FormField>

                        <FormField for="order-ward" :label="t(
                            'ordering::admin.orders_show.ward',
                        )
                            " :error="addressForm.errors.ward_code ||
                                (wardsError
                                    ? t(
                                        'ordering::admin.orders_show.could_not_load_list_wards',
                                    )
                                    : undefined)
                                " required>
                            <Combobox id="order-ward" v-model="addressForm.ward_code
                                " :options="wardOptions" :placeholder="t(
                                    'ordering::admin.orders_show.type_search_wards',
                                )
                                    " :disabled="!addressForm.province_code ||
                                    wardsLoading
                                    " />
                        </FormField>

                        <p v-if="wardsLoading" class="text-xs text-slate-500" role="status">
                            {{ t('ordering::admin.orders_show.loading_wards') }}
                        </p>
                    </template>

                    <template v-else>
                        <FormField :label="t(
                            'ordering::admin.orders_show.ward',
                        )
                            " :error="addressForm.errors.ward_name
                                ">
                            <input v-model="addressForm.ward_name
                                " :class="inputClass" />
                        </FormField>

                        <FormField :label="t(
                            'ordering::admin.orders_show.ward_code',
                        )
                            " :error="addressForm.errors.ward_code
                                " required>
                            <input v-model="addressForm.ward_code
                                " :class="inputClass" />
                        </FormField>

                        <FormField :label="t(
                            'ordering::admin.orders_show.province_city',
                        )
                            " :error="addressForm.errors.province_name
                                ">
                            <input v-model="addressForm.province_name
                                " :class="inputClass" />
                        </FormField>

                        <FormField :label="t(
                            'ordering::admin.orders_show.province_city_code',
                        )
                            " :error="addressForm.errors.province_code
                                " required>
                            <input v-model="addressForm.province_code
                                " :class="inputClass" />
                        </FormField>
                    </template>

                    <FormField :label="t(
                        'ordering::admin.orders_show.reason',
                    )
                        " :error="addressForm.errors.reason
                            " required>
                        <input v-model="addressForm.reason
                            " :class="inputClass" maxlength="255" />
                    </FormField>

                    <div class="flex gap-2">
                        <button type="submit" :class="primaryButton" :disabled="addressForm.processing ||
                            wardsLoading
                            ">
                            {{
                                t(
                                    'ordering::admin.orders_show.save',
                                )
                            }}
                        </button>

                        <button type="button" :class="secondaryButton" :disabled="addressForm.processing
                            " @click="closeAddress">
                            {{
                                t(
                                    'ordering::admin.orders_show.cancel',
                                )
                            }}
                        </button>
                    </div>
                </form>
            </section>

            <!-- Extension panels -->
            <section v-for="(panel, index) in panels" :key="index"
                class="rounded-lg border border-slate-200 bg-white p-4 text-sm">
                <h2 class="mb-2 font-semibold">
                    {{ panel.title }}
                </h2>

                <dl class="space-y-1">
                    <div v-for="row in panel.rows" :key="row.label" class="flex justify-between gap-3">
                        <dt class="text-slate-500">
                            {{ row.label }}
                        </dt>

                        <dd class="text-right">
                            {{ row.value }}
                        </dd>
                    </div>
                </dl>

                <div v-if="panel.actions?.length" class="mt-3 flex flex-wrap gap-2">
                    <button v-for="action in panel.actions" :key="action.key" type="button" :class="[
                        actionClass(action),
                        '!px-2.5 !py-1 text-xs',
                    ]" :disabled="actionPending" :data-panel-action="action.key
                            " @click="runAction(action)">
                        {{ action.label }}
                    </button>
                </div>

                <Link v-if="panel.link" :href="panel.link.url"
                    class="mt-2 inline-block text-xs text-indigo-600 hover:underline">
                    {{ panel.link.label }}
                </Link>
            </section>
        </aside>
    </div>
    <!-- Change size/colour -->
    <Dialog v-model:open="variantDialogOpen" :title="t('ordering::admin.orders_show.change_variant_title')"
        :subtitle="variantLine ? `${variantLine.name} · ${variantLine.variant_label || variantLine.sku}` : undefined"
        :dirty="variantForm.isDirty">
        <form id="change-variant-form" class="space-y-4" data-change-variant-form @submit.prevent="changeVariant">
            <FormField :label="t('ordering::admin.orders_show.change_variant_to')" :error="variantForm.errors.variant_id" for="change-variant-to" required>
                <Select id="change-variant-to" v-model="variantForm.variant_id" :options="variantOptions" :disabled="loadingVariantChoices"
                    :empty-label="t('ordering::admin.orders_show.change_variant_choose')" :empty-value="0" />
            </FormField>
            <p v-if="loadingVariantChoices || !lineVariantChoices.length" class="text-sm text-slate-500" aria-live="polite">
                {{ loadingVariantChoices ? t('ordering::admin.orders_show.change_variant_loading') : t('ordering::admin.orders_show.change_variant_none') }}
            </p>

            <FormField :label="t('ordering::admin.orders_show.change_variant_quantity')" :error="variantForm.errors.quantity" required
                :hint="t('ordering::admin.orders_show.change_variant_quantity_hint', { count: variantLine?.quantity ?? 0 })">
                <input v-model.number="variantForm.quantity" type="number" min="1" step="1" :max="variantLine?.quantity ?? 1"
                    :class="[inputClass, 'w-24']" required data-variant-quantity />
            </FormField>

            <FormField :label="t('ordering::admin.orders_show.change_variant_reason')" :error="variantForm.errors.reason" required>
                <input v-model="variantForm.reason" :class="inputClass" maxlength="255" required
                    :placeholder="t('ordering::admin.orders_show.change_variant_reason_placeholder')" data-variant-reason />
            </FormField>

            <p class="text-xs text-slate-500">{{ t('ordering::admin.orders_show.change_variant_help') }}</p>
        </form>

        <template #footer>
            <button type="submit" form="change-variant-form" :class="primaryButton" :disabled="!canSubmitVariantChange" data-variant-submit>
                {{ t('ordering::admin.orders_show.change_variant_submit') }}
            </button>
        </template>
    </Dialog>
</template>
