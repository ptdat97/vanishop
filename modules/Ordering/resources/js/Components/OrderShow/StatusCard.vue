<script setup lang="ts">
import { t } from '@admin/i18n';
import FormField from '@admin/Components/FormField.vue';
import Select from '@admin/Components/Select.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { compactButton, inputClass, primaryButton } from '@admin/styles';
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { orderStatusTone, paymentStatusTone } from '../../statusTones';
import { actionClass, type PanelAction, type StatusCardData, type StatusRow } from './types';

type BadgeTone =
    | 'neutral'
    | 'info'
    | 'success'
    | 'warning'
    | 'danger';

/** Thẻ "Trạng thái đơn": 4 chiều trạng thái, thao tác (trừ bước tiếp theo đã ở đầu trang) và ô đổi trạng thái. */
const props = defineProps<{
    statusCard: StatusCardData;
    orderStatus: string;
    actions: PanelAction[];
    pending: boolean;
}>();

const emit = defineEmits<{
    run: [action: PanelAction];
}>();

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

const statusForm = useForm({
    status: '',
    reason_code: '',
    reason: '',
});

const availableStatusOptions = computed(() =>
    props.statusCard.change.options.filter(
        (option) =>
            option.value !== props.orderStatus,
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
    () => props.orderStatus,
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
</script>

<template>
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

        <div v-if="actions.length" class="mt-3 flex flex-wrap gap-2 border-t border-slate-100 pt-3">
            <button v-for="action in actions" :key="action.key" type="button" :class="[
                actionClass(action),
                compactButton,
            ]" :disabled="pending" :data-status-action="action.key" @click="emit('run', action)">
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
</template>
