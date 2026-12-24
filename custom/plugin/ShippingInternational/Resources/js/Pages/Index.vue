<script setup lang="ts">
import { t } from '@admin/i18n';
import PageHeader from '@admin/Components/PageHeader.vue';
import { Head } from '@inertiajs/vue3';
import CountryRates, { type CountryRate } from '../Components/CountryRates.vue';

defineProps<{ countries: CountryRate[]; maxBands: number; can: { manage: boolean } }>();
</script>

<template>
    <div>
        <Head :title="t('vani-shipping-international::admin.rates.title')" />
        <PageHeader :title="t('vani-shipping-international::admin.rates.title')" :subtitle="t('vani-shipping-international::admin.rates.subtitle')" />
        <p v-if="!countries.length" class="rounded-lg border border-slate-200 bg-white p-5 text-sm text-slate-600">{{ t('vani-shipping-international::admin.rates.no_countries') }}</p>
        <div class="max-w-2xl space-y-6">
            <CountryRates v-for="country in countries" :key="country.code" :country="country" :max-bands="maxBands" :can-manage="can.manage" />
        </div>
    </div>
</template>
