<script setup lang="ts">
import { t } from '@admin/i18n';
import Combobox from '@admin/Components/Combobox.vue';
import FormField from '@admin/Components/FormField.vue';
import { useAdminForm, useLeaveGuard } from '@admin/forms';
import { inputClass, primaryButton, secondaryButton } from '@admin/styles';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import type { AddressDirectory, Division } from './types';

/** Thẻ Giao hàng: địa chỉ nhận và form đổi địa chỉ (chọn tỉnh/phường khi có danh mục địa giới). */
const props = defineProps<{
    /** URL của đơn (`…/orders/{id}`). */
    url: string;
    address: Record<string, string>;
    addressLines: string[];
    lockVersion: number;
    canEdit: boolean;
    /** Nước không dùng tỉnh/phường: nhập thành phố, bang, mã bưu chính. */
    international: boolean;
    addressDirectory: AddressDirectory | null;
}>();

const editingAddress = ref(false);

function addressData() {
    return {
        street_line:
            props.address.street_line ?? '',
        ward_name:
            props.address.ward_name ?? '',
        ward_code:
            props.address.ward_code ?? '',
        province_name:
            props.address.province_name ?? '',
        province_code:
            props.address.province_code ?? '',
        city: props.address.city ?? '',
        region: props.address.region ?? '',
        postal_code: props.address.postal_code ?? '',
        reason: '',
        lock_version: props.lockVersion,
    };
}

const {
    form: addressForm,
    save: submitAddress,
} = useAdminForm(addressData(), {
    leaveGuard: false,
    lockVersion: () => props.lockVersion,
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
        `${props.url}/shipping-address`,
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


useLeaveGuard(() => editingAddress.value && addressForm.isDirty);

onBeforeUnmount(() => {
    abortWardsRequest();
});
</script>

<template>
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
                canEdit &&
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
            <p v-for="(line, index) in addressLines" :key="index" :class="index === 0 ? '' : 'text-slate-600'">
                {{ line }}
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

            <template v-if="international">
                <FormField :label="t('ordering::admin.orders_show.city')" :error="addressForm.errors.city" required>
                    <input v-model="addressForm.city" :class="inputClass" />
                </FormField>
                <FormField :label="t('ordering::admin.orders_show.region')" :error="addressForm.errors.region">
                    <input v-model="addressForm.region" :class="inputClass" />
                </FormField>
                <FormField :label="t('ordering::admin.orders_show.postal_code')" :error="addressForm.errors.postal_code">
                    <input v-model="addressForm.postal_code" :class="inputClass" />
                </FormField>
            </template>

            <template v-else-if="addressDirectory">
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
</template>
