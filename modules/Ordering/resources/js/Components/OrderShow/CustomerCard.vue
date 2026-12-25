<script setup lang="ts">
import { t } from '@admin/i18n';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import FormField from '@admin/Components/FormField.vue';
import { useAdminForm, useLeaveGuard } from '@admin/forms';
import { inputClass, primaryButton, secondaryButton } from '@admin/styles';
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import type { customerRiskFlag } from '../../statusTones';

/** Thẻ Khách: liên hệ, lịch sử nhận hàng theo SĐT (đánh giá rủi ro trước khi xác nhận COD), ghi chú của khách, sửa SĐT của đơn (L144). */
const props = defineProps<{
    /** URL của đơn (`…/orders/{id}`). */
    url: string;
    lockVersion: number;
    canEditPhone: boolean;
    customer: {
        full_name: string;
        phone: string;
        email: string | null;
    };
    note: string | null;
    customerHistory: {
        orders: number;
        delivered: number;
        returned_to_sender: number;
        cancelled: number;
        orders_url: string | null;
    };
    customerFlag: ReturnType<typeof customerRiskFlag>;
}>();

const editingPhone = ref(false);

const { form: phoneForm, save } = useAdminForm({ phone: props.customer.phone, reason: '', lock_version: props.lockVersion }, {
    leaveGuard: false,
    lockVersion: () => props.lockVersion,
});

function openPhone(): void {
    phoneForm.defaults({ phone: props.customer.phone, reason: '', lock_version: props.lockVersion });
    phoneForm.reset();
    phoneForm.clearErrors();
    editingPhone.value = true;
}

function savePhone(): void {
    if (phoneForm.processing) return;

    save('put', `${props.url}/phone`, {
        preserveScroll: true,
        onSuccess: () => {
            editingPhone.value = false;
        },
    });
}

useLeaveGuard(() => editingPhone.value && phoneForm.isDirty);
</script>

<template>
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
            {{ customer.full_name }}
        </p>

        <p v-if="!editingPhone" class="flex items-center justify-between gap-2 text-slate-600">
            <span data-customer-phone>{{ customer.phone }}</span>
            <button v-if="canEditPhone" id="order-edit-phone" type="button" class="text-xs text-indigo-600 hover:underline" @click="openPhone">
                {{ t('ordering::admin.orders_show.edit_phone') }}
            </button>
        </p>

        <form v-else class="my-2 space-y-2" data-phone-form @submit.prevent="savePhone">
            <FormField for="order-phone" :label="t('ordering::admin.orders_show.new_phone')" :error="phoneForm.errors.phone"
                :hint="t('ordering::admin.orders_show.edit_phone_help')" required>
                <input id="order-phone" v-model="phoneForm.phone" type="tel" :class="inputClass" maxlength="20" autocomplete="off" />
            </FormField>
            <FormField for="order-phone-reason" :label="t('ordering::admin.orders_show.reason')" :error="phoneForm.errors.reason" required>
                <input id="order-phone-reason" v-model="phoneForm.reason" :class="inputClass" maxlength="255" />
            </FormField>
            <div class="flex gap-2">
                <button type="submit" :class="primaryButton" :disabled="phoneForm.processing">{{ t('ordering::admin.orders_show.save') }}</button>
                <button type="button" :class="secondaryButton" :disabled="phoneForm.processing" @click="editingPhone = false">
                    {{ t('ordering::admin.orders_show.cancel') }}
                </button>
            </div>
        </form>

        <p v-if="customer.email" class="text-slate-600">
            {{ customer.email }}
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

        <p v-if="note" class="mt-2 rounded bg-amber-50 p-2">
            {{
                t(
                    'ordering::admin.orders_show.customer_note_note',
                    { note },
                )
            }}
        </p>
    </section>
</template>
