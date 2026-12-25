<script setup lang="ts">
import MoneyInput from '@admin/Components/MoneyInput.vue';
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import MoneyText from '@admin/Components/MoneyText.vue';
import ExtensionActions from '@admin/Components/Extensions/ExtensionActions.vue';
import ExtensionTabs from '@admin/Components/Extensions/ExtensionTabs.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import type { ExtensionDetail } from '@admin/types';
import Select from '@admin/Components/Select.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { confirmAction } from '@admin/confirm';
import { useAdminForm } from '@admin/forms';
import { provideCurrency, useMoney } from '@admin/money';
import { labelOptions } from '@admin/options';
import { dangerButton, inputClass, primaryButton, secondaryButton } from '@admin/styles';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { type ReturnLabels, returnStatusTone } from '../../labels';

const props = defineProps<{
    baseUrl: string;
    labels: ReturnLabels;
    orderUrl: string;
    orderNumber: string | null;
    return: {
        id: number;
        number: string;
        status: string;
        reasonCode: string;
        customerNote: string | null;
        refundAmount: number;
        currencyCode: string;
        refundedAmount: number | null;
        lines: Array<{ id: number; sku: string; name: string; quantity: number; refund_amount: number; condition: string | null; exchange_sku: string | null; components: Array<{ variant_id: number; sku: string; name: string; variant: string; quantity: number; damaged_quantity: number }> }>;
        events: Array<{ from: string | null; to: string; note: string | null; source: string | null; at: string }>;
        lockVersion: number;
        resolution: 'refund' | 'exchange';
        returnTrackingNumber: string | null;
        attachments: Array<{ id: number; url: string }>;
    };
    exchangeQuote: null | {
        lines: Array<{ return_line_id: number; sku: string; quantity: number; unit_amount: number; credit: number; same_product: boolean }>;
        payable: number;
        refund: number;
    };
    replacementOrder: null | { number: string | null; url: string };
    /** Hoàn bằng chuyển khoản tay (L152): tài khoản đang lưu của đơn; null = cổng tự hoàn. */
    refundAccount: { saved: string | null } | null;
    /** Thao tác + tab của plugin (EP v3 X1). */
    extensions: ExtensionDetail & { id: number };
    can: { approve: boolean; reject: boolean; in_transit: boolean; receive: boolean; resolve: boolean };
    /** Hãng đã giao đơn có thể đến lấy hàng trả (EP v3 X3). */
    pickupCarrier: string | null;
    returnShipping: { store_fault: boolean; fee: number; payer: 'customer' | 'store' | null };
}>();

async function bookPickup(): Promise<void> {
    if ((await confirmAction({ title: t('returns::admin.returns_show.ask_pickup_carrier_collect_return', { pickup_carrier: props.pickupCarrier }), message: t('returns::admin.returns_show.carrier_goes_order_s_delivery'), confirmLabel: t('returns::admin.returns_show.call_carrier') })) !== false) {
        router.post(`${props.baseUrl}/${props.return.id}/pickup`, {}, { preserveScroll: true });
    }
}

// Mọi số tiền trên trang theo tiền tệ của đơn (ADR-061).
provideCurrency(() => props.return.currencyCode);
const money = useMoney(() => props.return.currencyCode);
const columns = computed(() => [
    { key: 'name', label: t('returns::admin.returns_show.products') },
    { key: 'quantity', label: 'SL' },
    { key: 'refund_amount', label: isExchange.value ? t('returns::admin.returns_show.value_returned') : t('returns::admin.returns_show.refund') },
    ...(isExchange.value ? [{ key: 'exchange_sku', label: t('returns::admin.returns_show.exchange'), class: 'font-mono text-xs' }] : []),
    { key: 'condition', label: t('returns::admin.returns_show.availability') },
]);
const url = computed(() => `${props.baseUrl}/${props.return.id}`);
const errors = computed(() => usePage().props.errors as Record<string, string>);
const conditions = reactive<Record<number, string>>(Object.fromEntries(props.return.lines.map((line) => [line.id, 'sellable'])));
// Set hỏng một phần (ADR-059): số hỏng theo dòng → SKU món; phần còn lại nhập kho.
const damaged = reactive<Record<number, Record<number, number>>>(Object.fromEntries(props.return.lines.filter((line) => line.components.length).map((line) => [line.id, Object.fromEntries(line.components.map((item) => [item.variant_id, 0]))])));
const partialIncomplete = computed(() => Object.entries(damaged).some(([id, items]) => conditions[Number(id)] === 'partial' && !Object.values(items).some((quantity) => quantity > 0)));
const conditionOptions = (isSet: boolean) => labelOptions(props.labels.condition).filter((option) => isSet || option.value !== 'partial');
// Phí ship trả hàng (L10): lý do "lỗi do cửa hàng" → mặc định cửa hàng chịu (không trừ tiền hoàn); CSKH đổi được.
const { form: resolveForm, save: saveResolution } = useAdminForm({
    amount: props.return.refundAmount,
    note: '',
    return_shipping_fee: 0 as number,
    return_shipping_payer: (props.returnShipping.store_fault ? 'store' : 'customer') as 'customer' | 'store',
});
const refundAfterShipping = computed(() =>
    resolveForm.return_shipping_payer === 'customer' ? Math.max(0, (resolveForm.amount || 0) - (resolveForm.return_shipping_fee || 0)) : resolveForm.amount || 0,
);
const isExchange = computed(() => props.return.resolution === 'exchange');

async function transition(to: string): Promise<void> {
    let note: string | null = null;
    if (to === 'rejected') {
        const reason = await confirmAction({ title: t('returns::admin.returns_show.reject_request_number', { number: props.return.number }), confirmLabel: t('returns::admin.returns_show.reject'), tone: 'danger', reason: { label: t('returns::admin.returns_show.rejection_reason'), required: true } });
        if (reason === false) return;
        note = reason;
    }
    router.post(`${url.value}/transition`, { to, note, lock_version: props.return.lockVersion }, { preserveScroll: true });
}

const receiving = ref(false);
function receive(): void {
    if (receiving.value || partialIncomplete.value) return;
    receiving.value = true;
    router.post(`${url.value}/receive`, { conditions, damaged: Object.fromEntries(Object.entries(damaged).filter(([id]) => conditions[Number(id)] === 'partial')) }, { preserveScroll: true, onFinish: () => (receiving.value = false) });
}

function resolve(): void {
    saveResolution('post', `${url.value}/resolve`, { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('returns::admin.returns_show.return_exchange_number', { number: props.return.number })" />
    <PageHeader :back-url="baseUrl" :title="t('returns::admin.returns_show.request_number', { number: props.return.number })">
        <template #badges><StatusBadge :label="labels.return_status[props.return.status] ?? props.return.status" :tone="returnStatusTone(props.return.status)" /></template>
        <Link :href="orderUrl" :class="secondaryButton">{{ t('returns::admin.returns_show.order_order_number', { order_number: orderNumber }) }}</Link>
        <button v-if="can.approve" type="button" :class="primaryButton" @click="transition('approved')">{{ t('returns::admin.returns_show.approve') }}</button>
        <button v-if="can.in_transit" type="button" :class="secondaryButton" @click="transition('in_transit')">{{ t('returns::admin.returns_show.customer_shipped') }}</button>
        <button v-if="pickupCarrier" type="button" :class="secondaryButton" data-pickup @click="bookPickup">{{ t('returns::admin.returns_show.ask_pickup_carrier_collect_return_2', { pickup_carrier: pickupCarrier }) }}</button>
        <button v-if="can.reject" type="button" :class="dangerButton" @click="transition('rejected')">{{ t('returns::admin.returns_show.reject') }}</button>
        <ExtensionActions :actions="extensions.actions" :ids="[extensions.id]" />
    </PageHeader>
    <ExtensionTabs :tabs="extensions.tabs" class="mb-4" />
    <p v-if="props.return.customerNote" class="mb-4 rounded bg-amber-50 p-3 text-sm">{{ t('returns::admin.returns_show.customer_note_customer_note', { customer_note: props.return.customerNote }) }}</p>
    <div v-if="props.return.attachments?.length" class="mb-4 flex flex-wrap gap-2" data-return-photos>
        <a v-for="photo in props.return.attachments" :key="photo.id" :href="photo.url" target="_blank" rel="noopener"><img :src="photo.url" :alt="t('returns::admin.returns_show.customer_photos')" class="h-24 w-24 rounded border border-slate-200 object-cover" /></a>
    </div>
    <p v-if="props.return.returnTrackingNumber" class="mb-4 rounded bg-slate-50 p-3 text-sm">{{ t('returns::admin.returns_show.return_tracking_number_sent_customer') }} <span class="font-mono">{{ props.return.returnTrackingNumber }}</span></p>

    <p v-if="refundAccount && !isExchange" class="mb-4 rounded bg-slate-50 p-3 text-sm" data-refund-account>{{ t('returns::admin.returns_show.refund_account') }} <strong v-if="refundAccount.saved" class="select-all">{{ refundAccount.saved }}</strong><template v-else>{{ t('returns::admin.returns_show.refund_account_missing') }}</template></p>

    <section class="mb-6 space-y-2">
        <DataTable :columns="columns" :rows="props.return.lines" :row-label="(line) => line.sku">
            <template #cell-name="{ row }">
                {{ row.name }}<div class="font-mono text-xs text-slate-400">{{ row.sku }}</div>
                <ul v-if="row.components.length" class="mt-1 space-y-0.5 border-l-2 border-slate-200 pl-2 text-xs text-slate-600" data-set-components>
                    <li v-for="item in row.components" :key="item.variant_id">
                        {{ item.quantity }} × {{ item.name }} <span class="font-mono text-slate-400">{{ item.sku }}<template v-if="item.variant"> · {{ item.variant }}</template></span>
                        <span v-if="item.damaged_quantity && row.condition === 'partial'" class="ml-1 text-red-600">{{ t('returns::admin.returns_show.damaged_count', { count: item.damaged_quantity }) }}</span>
                    </li>
                </ul>
            </template>
            <template #cell-refund_amount="{ row }"><MoneyText :amount="row.refund_amount" /></template>
            <template #cell-exchange_sku="{ row }">{{ row.exchange_sku ?? '—' }}</template>
            <template #cell-condition="{ row }">
                <Select v-if="can.receive" v-model="conditions[row.id]" :options="conditionOptions(row.components.length > 0)" :aria-label="t('returns::admin.returns_show.availability')" />
                <div v-if="can.receive && conditions[row.id] === 'partial'" class="mt-2 space-y-1 text-xs" data-damaged-items>
                    <p class="text-slate-600">{{ t('returns::admin.returns_show.damaged_items') }}</p>
                    <label v-for="item in row.components" :key="item.variant_id" class="flex items-center gap-2">
                        <input v-model.number="damaged[row.id][item.variant_id]" type="number" min="0" :max="item.quantity" :class="inputClass" class="!w-16 !py-1" :aria-label="t('returns::admin.returns_show.damaged_quantity', { sku: item.sku })" />
                        <span>/ {{ item.quantity }} {{ item.name }}</span>
                    </label>
                </div>
                <StatusBadge v-if="!can.receive && row.condition" :label="labels.condition[row.condition] ?? row.condition" :tone="row.condition === 'damaged' ? 'danger' : row.condition === 'partial' ? 'warning' : 'success'" />
                <span v-else-if="!can.receive">—</span>
            </template>
        </DataTable>
        <div class="flex items-center justify-between rounded-lg border border-slate-200 bg-white p-4 text-sm">
            <span>
                {{ t('returns::admin.returns_show.calculated_refund_total') }} <strong><MoneyText :amount="props.return.refundAmount" /></strong><span v-if="props.return.refundedAmount !== null"> {{ t('returns::admin.returns_show.refunded') }} <MoneyText :amount="props.return.refundedAmount" /></span>
                <span v-if="returnShipping.fee > 0"> {{ t('returns::admin.returns_show.return_shipping_fee') }} <MoneyText :amount="returnShipping.fee" /> ({{ returnShipping.payer === 'store' ? t('returns::admin.returns_show.paid_store') : t('returns::admin.returns_show.paid_customer') }})</span>
            </span>
            <button v-if="can.receive" type="button" :class="primaryButton" :disabled="receiving || partialIncomplete" data-receive @click="receive">{{ t('returns::admin.returns_show.confirm_goods_received') }}</button>
        </div>
    </section>

    <p v-if="replacementOrder" class="mb-6 rounded bg-emerald-50 p-3 text-sm">
        {{ t('returns::admin.returns_show.exchanged_replacement_order') }} <Link :href="replacementOrder.url" class="font-medium text-indigo-600 hover:underline">{{ replacementOrder.number }}</Link>.
    </p>

    <form v-if="can.resolve && isExchange && exchangeQuote" class="mb-6 grid max-w-xl gap-3 rounded-lg border border-slate-200 bg-white p-5" @submit.prevent="resolve">
        <p class="font-medium">{{ t('returns::admin.returns_show.complete_exchange') }}</p>
        <ul class="space-y-1 text-sm">
            <li v-for="line in exchangeQuote.lines" :key="line.return_line_id" class="flex justify-between gap-4">
                <span><span class="font-mono">{{ line.sku }}</span> × {{ line.quantity }} <span class="text-xs text-slate-500">{{ line.same_product ? t('returns::admin.returns_show.same_product_no_price_difference') : t('returns::admin.returns_show.current_price_unit_amount', { unit_amount: money(line.unit_amount) }) }}</span></span>
                <span>{{ money(line.same_product ? 0 : line.unit_amount * line.quantity - line.credit) }}</span>
            </li>
        </ul>
        <p class="text-sm">
            {{ t('returns::admin.returns_show.customer_pays_cod_replacement_order') }} <strong><MoneyText :amount="exchangeQuote.payable" /></strong> {{ t('returns::admin.returns_show.refund_customer') }} <strong><MoneyText :amount="exchangeQuote.refund" /></strong> {{ t('returns::admin.returns_show.shipping_fee') }} <MoneyText :amount="0" />
        </p>
        <input v-model="resolveForm.note" :class="inputClass" :placeholder="t('returns::admin.returns_show.note')" />
        <p v-for="(error, key) in resolveForm.errors" :key="key" class="text-sm text-red-600">{{ error }}</p>
        <button type="submit" :class="primaryButton" :disabled="resolveForm.processing">{{ t('returns::admin.returns_show.create_replacement_order_complete') }}</button>
    </form>

    <form v-if="can.resolve && !isExchange" class="mb-6 grid max-w-md gap-3 rounded-lg border border-slate-200 bg-white p-5" @submit.prevent="resolve">
        <p class="font-medium">{{ t('returns::admin.returns_show.complete_refund') }}</p>
        <MoneyInput v-model="resolveForm.amount" :max="props.return.refundAmount" :aria-label="t('returns::admin.returns_show.refund')" />
        <fieldset class="grid gap-2 rounded border border-slate-200 p-3 text-sm" data-return-shipping>
            <legend class="px-1 font-medium">{{ t('returns::admin.returns_show.return_shipping_fee_2') }}</legend>
            <MoneyInput v-model="resolveForm.return_shipping_fee" :aria-label="t('returns::admin.returns_show.return_shipping_fee_2')" />
            <label class="flex items-center gap-2"><input v-model="resolveForm.return_shipping_payer" type="radio" value="store" /> {{ t('returns::admin.returns_show.paid_store_not_deducted_from') }}</label>
            <label class="flex items-center gap-2"><input v-model="resolveForm.return_shipping_payer" type="radio" value="customer" /> {{ t('returns::admin.returns_show.paid_customer_deducted_from_refund') }}</label>
            <p v-if="returnShipping.store_fault" class="text-xs text-amber-700">{{ t('returns::admin.returns_show.return_reason_store_s_fault') }}</p>
            <p class="text-slate-600">{{ t('returns::admin.returns_show.customer_receives') }} <strong><MoneyText :amount="refundAfterShipping" /></strong></p>
        </fieldset>
        <input v-model="resolveForm.note" :class="inputClass" :placeholder="t('returns::admin.returns_show.note_damage_fee_deducted')" />
        <p v-for="(error, key) in resolveForm.errors" :key="key" class="text-sm text-red-600">{{ error }}</p>
        <button type="submit" :class="primaryButton" :disabled="resolveForm.processing">{{ t('returns::admin.returns_show.completed') }}</button>
    </form>

    <p v-if="props.return.status === 'received' && !can.resolve" class="mb-6 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm" data-awaiting-refund-permission>{{ t('returns::admin.returns_show.awaiting_refund_permission') }}</p>

    <section class="rounded-lg border border-slate-200 bg-white p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ t('returns::admin.returns_show.history') }}</h2>
        <ol class="space-y-1">
            <li v-for="(event, index) in props.return.events" :key="index">
                <span class="text-xs text-slate-400">{{ event.at }}</span> · {{ labels.return_status[event.to] ?? event.to }}
                <span v-if="event.note" class="text-slate-500">({{ event.note }})</span>
                <span v-if="event.source" class="text-xs text-slate-400"> · {{ event.source }}</span>
            </li>
        </ol>
    </section>
</template>
