<script lang="ts">
export type Band = { max_grams: number | null; fee: number | null };
export type CountryRate = { code: string; name: string; currency: string; bands: Band[]; lock_version: number | null; update_url: string };
</script>

<script setup lang="ts">
import { t } from '@admin/i18n';
import { useAdminForm } from '@admin/forms';
import CloseIcon from '@admin/Components/CloseIcon.vue';
import FormField from '@admin/Components/FormField.vue';
import MoneyInput from '@admin/Components/MoneyInput.vue';
import { dangerButton, inputClass, primaryButton, secondaryButton } from '@admin/styles';
import { computed } from 'vue';

/** Bảng mức cân và phí của một nước, lưu riêng từng nước. */
const props = defineProps<{ country: CountryRate; maxBands: number; canManage: boolean }>();

const { form, save } = useAdminForm(
    { bands: props.country.bands.map((band): Band => ({ ...band })), lock_version: props.country.lock_version },
    { lockVersion: () => props.country.lock_version },
);
const errors = computed(() => form.errors as Record<string, string | undefined>);
</script>

<template>
    <form class="space-y-4 rounded-lg border border-slate-200 bg-white p-5" :data-country="country.code" @submit.prevent="save('put', country.update_url)">
        <h2 class="font-medium">{{ country.name }} ({{ country.currency }})</h2>
        <p v-if="!country.bands.length" class="text-sm text-amber-700" data-missing-rates>
            <strong class="font-medium">{{ t('vani-shipping-international::admin.rates.missing') }}.</strong> {{ t('vani-shipping-international::admin.rates.missing_hint') }}
        </p>
        <div v-for="(band, index) in form.bands" :key="index" class="flex items-start gap-3" data-band>
            <FormField class="flex-1" :label="t('vani-shipping-international::admin.rates.up_to')" :error="errors[`bands.${index}.max_grams`]" required>
                <input v-model.number="band.max_grams" type="number" min="1" :class="inputClass" :disabled="!canManage" />
            </FormField>
            <FormField class="flex-1" :label="t('vani-shipping-international::admin.rates.fee')" :error="errors[`bands.${index}.fee`]" required>
                <MoneyInput v-model="band.fee" :currency="country.currency" :disabled="!canManage" />
            </FormField>
            <button v-if="canManage" type="button" :class="dangerButton" class="mt-6" :aria-label="t('vani-shipping-international::admin.rates.remove', { number: index + 1 })" @click="form.bands.splice(index, 1)"><CloseIcon class="my-0.5 size-4" /></button>
        </div>
        <p v-if="errors.bands" class="text-sm text-red-600">{{ errors.bands }}</p>
        <div v-if="canManage" class="flex justify-between gap-3">
            <button type="button" :class="secondaryButton" :disabled="form.bands.length >= maxBands" data-add-band @click="form.bands.push({ max_grams: null, fee: null })">{{ t('vani-shipping-international::admin.rates.add') }}</button>
            <button type="submit" :class="primaryButton" :disabled="form.processing || !form.isDirty">{{ t('vani-shipping-international::admin.rates.save') }}</button>
        </div>
    </form>
</template>
