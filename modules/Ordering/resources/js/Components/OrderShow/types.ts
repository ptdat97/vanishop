import type { ConfirmField } from '@admin/confirm';
import {
    dangerButton,
    primaryButton,
    secondaryButton,
} from '@admin/styles';
import type PricingTrace from '../PricingTrace.vue';

/** Kiểu dữ liệu dùng chung của trang đơn Admin (`Orders/Show`) và các thẻ con. */

export type Division = {
    code: string;
    name: string;
};

export type PanelAction = {
    key: string;
    label: string;
    url?: string;
    /** Có thì nút chép chuỗi này, không gọi máy chủ. */
    copy?: string;
    data?: Record<string, string | number | boolean>;
    fields?: ConfirmField[];
    confirm?: string;
    tone?: 'primary' | 'secondary' | 'danger';
    primary?: boolean;
};

export type OrderLine = {
    id: number;
    variant_id: number;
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
    /** Món của set (ADR-059), số lượng đã nhân số set; rỗng = SKU thường. */
    components: Array<{ variant_id: number; sku: string; name: string; variant: string; quantity: number }>;
};

export type OrderEvent = {
    type: string;
    kind: string;
    day: string;
    time: string;
    from: string | null;
    to: string | null;
    to_label: string | null;
    reason: string | null;
    source: string | null;
    actor: string | null;
    data: Record<string, unknown> | null;
    at: string;
    ts?: number;
};

export type TimelineEntry = {
    ts: number;
    at: string;
    day: string;
    time: string;
    kind: string;
    title: string;
    detail: string | null;
    source: string | null;
};

export type StatusChangeOption = {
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

export type StatusRow = {
    key: 'order' | 'payment' | 'fulfillment' | 'return';
    label: string;
    code: string;
    text: string;
};

export type StatusCardData = {
    rows: StatusRow[];
    actions: PanelAction[];
    change: {
        url: string;
        options: StatusChangeOption[];
    };
};

export type AddressDirectory = {
    labels: { region: string; city: string };
    regions: Division[];
    cities: Division[];
    url: string;
};

export type AddressFormat = {
    directory: boolean;
    region_required: boolean;
    postal_code: boolean;
    postal_code_required: boolean;
};

/** order_line_id → variant cùng sản phẩm đang bán (`available` null = không theo dõi tồn). */
export type VariantChoices = Record<number, Array<{ variant_id: number; sku: string; label: string; available: number | null }>>;

export type OrderView = {
    id: number;
    number: string;
    orderStatus: string;
    paymentStatus: string;
    fulfillmentStatus: string;
    paymentMethod: string;
    currencyCode: string;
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
        /** Còn phải thu khi giao: cả đơn khi trả khi nhận hàng, phần thu thêm khi đơn đã trả trước. */
        due_on_delivery: number;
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

export function actionClass(action: PanelAction): string {
    switch (action.tone) {
        case 'primary':
            return primaryButton;

        case 'danger':
            return dangerButton;

        default:
            return secondaryButton;
    }
}
