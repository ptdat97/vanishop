<script setup lang="ts">
import { t } from '@admin/i18n';
import Combobox from '@admin/Components/Combobox.vue';
import FormField from '@admin/Components/FormField.vue';
import { useAdminForm, useLeaveGuard } from '@admin/forms';
import { inputClass, primaryButton, secondaryButton } from '@admin/styles';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import type { AddressDirectory, AddressFormat, Division } from './types';

/** Thẻ Giao hàng: địa chỉ nhận và form đổi địa chỉ theo nước của đơn (chọn vùng, thành phố khi có danh mục địa giới). */
const props = defineProps<{
    /** URL của đơn (`…/orders/{id}`). */
    url: string;
    address: Record<string, string>;
    addressLines: string[];
    lockVersion: number;
    canEdit: boolean;
    /** Người xem không có `customers.pii`: số nhà là bản che, ô nhập phải để trống. */
    streetHidden: boolean;
    addressFormat: AddressFormat;
    addressDirectory: AddressDirectory | null;
}>();

const editingAddress = ref(false);

function addressData() {
    return {
        street_line:
            props.streetHidden ? '' : (props.address.street_line ?? ''),
        city: props.address.city ?? '',
        city_code: props.address.city_code ?? '',
        region: props.address.region ?? '',
        region_code: props.address.region_code ?? '',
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

const cities = ref<Division[]>(
    props.addressDirectory?.cities ?? [],
);

const citiesError = ref(false);
const citiesLoading = ref(false);

let citiesController: AbortController | null = null;
let citiesRequestId = 0;

const regionOptions = computed(() =>
    (props.addressDirectory?.regions ?? []).map(
        (region) => ({
            value: region.code,
            label: region.name,
        }),
    ),
);

const cityOptions = computed(() =>
    cities.value.map((city) => ({
        value: city.code,
        label: city.name,
    })),
);

function abortCitiesRequest(): void {
    citiesController?.abort();
    citiesController = null;
    citiesRequestId++;
    citiesLoading.value = false;
}

watch(editingAddress, (open) => {
    if (!open) {
        abortCitiesRequest();
        return;
    }

    addressForm.defaults(addressData());
    addressForm.reset();
    addressForm.clearErrors();

    cities.value = props.addressDirectory?.cities ?? [];
    citiesError.value = false;
});

async function loadCities(): Promise<void> {
    abortCitiesRequest();

    addressForm.city_code = '';
    addressForm.city = '';
    cities.value = [];
    citiesError.value = false;

    const directory = props.addressDirectory;
    const regionCode = addressForm.region_code;

    if (!directory || !regionCode) return;

    const controller = new AbortController();
    const requestId = ++citiesRequestId;

    citiesController = controller;
    citiesLoading.value = true;

    try {
        const response = await fetch(
            `${directory.url}/${encodeURIComponent(
                regionCode,
            )}/cities`,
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
            requestId !== citiesRequestId
        ) {
            return;
        }

        if (!Array.isArray(result.data)) {
            throw new Error('Invalid cities response');
        }

        cities.value = result.data;
    } catch {
        if (
            !controller.signal.aborted &&
            requestId === citiesRequestId
        ) {
            citiesError.value = true;
        }
    } finally {
        if (requestId === citiesRequestId) {
            citiesLoading.value = false;
            citiesController = null;
        }
    }
}

function saveAddress(): void {
    if (addressForm.processing || citiesLoading.value) {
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
    abortCitiesRequest();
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
                    " :hint="streetHidden ? t('ordering::admin.orders_show.street_hidden_help') : undefined" required>
                <input id="order-street-line" v-model="addressForm.street_line
                    " :class="inputClass" />
            </FormField>

            <template v-if="addressDirectory">
                <FormField for="order-region" :label="addressDirectory.labels.region" :error="addressForm.errors.region_code" required>
                    <Combobox id="order-region" v-model="addressForm.region_code" :options="regionOptions" :placeholder="t('ordering::admin.orders_show.type_to_search')" @select="loadCities" />
                </FormField>
                <FormField for="order-city" :label="addressDirectory.labels.city" :error="addressForm.errors.city_code || (citiesError ? t('ordering::admin.orders_show.could_not_load_list') : undefined)" required>
                    <Combobox id="order-city" v-model="addressForm.city_code" :options="cityOptions" :placeholder="t('ordering::admin.orders_show.type_to_search')" :disabled="!addressForm.region_code || citiesLoading" />
                </FormField>
                <p v-if="citiesLoading" class="text-xs text-slate-500" role="status">
                    {{ t('ordering::admin.orders_show.loading_list') }}
                </p>
            </template>
            <template v-else>
                <FormField :label="t('ordering::admin.orders_show.city')" :error="addressForm.errors.city" required>
                    <input v-model="addressForm.city" :class="inputClass" maxlength="120" data-address-city />
                </FormField>
                <FormField :label="t('ordering::admin.orders_show.region')" :error="addressForm.errors.region" :required="addressFormat.region_required">
                    <input v-model="addressForm.region" :class="inputClass" maxlength="120" data-address-region />
                </FormField>
            </template>
            <FormField v-if="addressFormat.postal_code" :label="t('ordering::admin.orders_show.postal_code')" :error="addressForm.errors.postal_code" :required="addressFormat.postal_code_required">
                <input v-model="addressForm.postal_code" :class="inputClass" maxlength="16" />
            </FormField>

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
                    citiesLoading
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
