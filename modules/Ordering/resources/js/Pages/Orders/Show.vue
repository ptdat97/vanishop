<script setup lang="ts">
import { t } from '@admin/i18n';
import Icon from '@admin/Components/Icon.vue';
import ExtensionActions from '@admin/Components/Extensions/ExtensionActions.vue';
import ExtensionTabs from '@admin/Components/Extensions/ExtensionTabs.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { copyText } from '@admin/clipboard';
import { toast } from '@admin/toast';
import { provideCurrency } from '@admin/money';
import { useShortcut } from '@admin/useShortcut';
import { confirmAction, promptFields } from '@admin/confirm';
import { compactButton, primaryButton, secondaryButton } from '@admin/styles';
import type { ExtensionDetail } from '@admin/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AddLinesDialog from '../../Components/OrderShow/AddLinesDialog.vue';
import ChangeShippingFeeDialog from '../../Components/OrderShow/ChangeShippingFeeDialog.vue';
import ChangeVariantDialog from '../../Components/OrderShow/ChangeVariantDialog.vue';
import CustomerCard from '../../Components/OrderShow/CustomerCard.vue';
import OrderHistory from '../../Components/OrderShow/OrderHistory.vue';
import ReplaceLineDialog from '../../Components/OrderShow/ReplaceLineDialog.vue';
import OrderLines from '../../Components/OrderShow/OrderLines.vue';
import ShippingAddressCard from '../../Components/OrderShow/ShippingAddressCard.vue';
import StatusCard from '../../Components/OrderShow/StatusCard.vue';
import {
    actionClass,
    type AddressDirectory,
    type AddressFormat,
    type OrderView,
    type PanelAction,
    type StatusCardData,
    type TimelineEntry,
    type VariantChoices,
} from '../../Components/OrderShow/types';
import {
    customerRiskFlag,
    paymentStatusTone,
    riskTone,
    stageTone,
    type RiskSignal,
} from '../../statusTones';

/* --------------------------------------------------------------------------
 * Props
 * -------------------------------------------------------------------------- */

const props = defineProps<{
    baseUrl: string;
    listUrl: string;

    order: OrderView;
    /** Tên bảng giá theo mã (phần giá của đơn). */
    priceListNames: Record<string, string>;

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

    statusCard: StatusCardData;

    risks: RiskSignal[];

    customerHistory: {
        orders: number;
        delivered: number;
        returned_to_sender: number;
        cancelled: number;
        orders_url: string | null;
    };

    printUrl: string;
    /** Đơn quốc tế: hoá đơn thương mại kèm kiện hàng. */
    commercialInvoiceUrl: string | null;
    timeline: TimelineEntry[];

    can: {
        confirm: boolean;
        cancel: boolean;
        cancel_lines: boolean;
        change_address: boolean;
        change_phone: boolean;
        change_variant: boolean;
        change_shipping_fee: boolean;
        add_lines: boolean;
        replace_line: boolean;
        note: boolean;
    };

    /** Tải khi mở hộp đổi size/màu. */
    variantChoices?: VariantChoices;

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

    streetHidden: boolean;
    addressLines: string[];
    addressFormat: AddressFormat;
    addressDirectory: AddressDirectory | null;
}>();

// Mọi số tiền trên trang theo tiền tệ của đơn (ADR-061).
provideCurrency(() => props.order.currencyCode);

/* --------------------------------------------------------------------------
 * Shared
 * -------------------------------------------------------------------------- */

const page = usePage();

const url = computed(
    () => `${props.baseUrl}/${props.order.id}`,
);

const orderIds = computed(() => [props.order.id]);

/** Huỷ một phần: nút ở đầu trang, form ở bảng dòng hàng. */
const cancellingLines = ref(false);

const historyCard = ref<InstanceType<typeof OrderHistory> | null>(null);
const shippingFeeDialog = ref<InstanceType<typeof ChangeShippingFeeDialog> | null>(null);
const addLinesDialog = ref<InstanceType<typeof AddLinesDialog> | null>(null);
const replaceLineDialog = ref<InstanceType<typeof ReplaceLineDialog> | null>(null);
const variantDialog = ref<InstanceType<typeof ChangeVariantDialog> | null>(null);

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

async function runAction(action: PanelAction): Promise<void> {
    if (actionPending.value) return;

    if (action.copy !== undefined) {
        const copied = await copyText(action.copy);
        toast(t(copied ? 'ordering::admin.orders_show.copied' : 'ordering::admin.orders_show.copy_failed'), copied ? 'success' : 'error');
        return;
    }

    const target = action.url;
    if (target === undefined) return;

    actionPending.value = true;

    try {
        let values: Record<string, string> = {};

        if (action.fields?.length) {
            const result = await promptFields({
                title: action.label,
                message: action.confirm,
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
            target,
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
 * Shortcuts
 * -------------------------------------------------------------------------- */

// Phím tắt của trang đơn (bảng "Phím tắt" — phím ?): bước tiếp theo luôn hỏi lại trước khi chạy.
useShortcut('mod+enter', () => {
    const action = nextAction.value;
    if (!action || actionPending.value) return;
    runAction(action.fields?.length || action.confirm ? action : { ...action, confirm: t('ordering::admin.orders_show.shortcut_confirm_next', { action: action.label }) });
}, { label: t('ordering::admin.orders_show.shortcut_next_action') });
useShortcut('n', () => historyCard.value?.focusNote(), { label: t('ordering::admin.orders_show.shortcut_note') });
useShortcut('p', () => window.open(props.printUrl, '_blank', 'noopener'), { label: t('ordering::admin.orders_show.print_packing_slip') });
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
        <a v-if="commercialInvoiceUrl" :href="commercialInvoiceUrl" target="_blank" rel="noopener" :class="secondaryButton">
            {{ t('ordering::admin.orders_show.print_commercial_invoice') }}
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

            <Icon v-if="index < steps.length - 1" name="chevron-right" class="size-3.5 shrink-0 text-slate-300" />
        </li>
    </ol>

    <!-- Điện thoại: hai cột thành một dòng thẻ phẳng (`contents`), thẻ Trạng thái đơn và Khách hàng lên đầu. -->
    <div class="grid gap-4 lg:grid-cols-3 lg:gap-6">
        <!-- Main content -->
        <div class="max-lg:contents lg:col-span-2 lg:space-y-6" data-grid-contents>
            <!-- Order lines -->
            <OrderLines v-model:cancelling="cancellingLines" :url="url" :order="order" :price-list-names="priceListNames" :can="can"
                @change-variant="variantDialog?.open($event)" @change-shipping-fee="shippingFeeDialog?.open()"
                @add-lines="addLinesDialog?.open($event)" @replace-line="replaceLineDialog?.open($event)" />

            <!-- Plugin tabs -->
            <ExtensionTabs :tabs="extensions.tabs" />

            <!-- Timeline -->
            <OrderHistory ref="historyCard" :url="url" :events="order.events" :timeline="timeline" :can-note="can.note"
                :labels="labels" />
        </div>

        <!-- Sidebar -->
        <aside class="max-lg:contents lg:space-y-4" data-grid-contents>
            <!-- Status card -->
            <StatusCard :status-card="statusCard" :order-status="order.orderStatus" :actions="statusCardActions"
                :pending="actionPending" @run="runAction" />

            <!-- Customer -->
            <CustomerCard :url="url" :lock-version="order.lockVersion" :can-edit-phone="can.change_phone" :customer="order.customer" :note="order.note" :customer-history="customerHistory"
                :customer-flag="customerFlag" />

            <!-- Shipping address -->
            <ShippingAddressCard :url="url" :address="order.shippingAddress" :lock-version="order.lockVersion"
                :can-edit="can.change_address" :street-hidden="streetHidden" :address-format="addressFormat" :address-lines="addressLines" :address-directory="addressDirectory" />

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
                        compactButton,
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
    <ChangeVariantDialog ref="variantDialog" :url="url" :lock-version="order.lockVersion" :variant-choices="variantChoices" />
    <!-- Add items -->
    <AddLinesDialog ref="addLinesDialog" :url="url" :order="order" />

    <ReplaceLineDialog ref="replaceLineDialog" :url="url" :order="order" />
    <!-- Change shipping fee -->
    <ChangeShippingFeeDialog ref="shippingFeeDialog" :url="url" :order="order" />
</template>
