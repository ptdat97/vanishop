<script setup lang="ts">
import { t } from '@admin/i18n';
import type { Option } from '@admin/types';
import PageHeader from '@admin/Components/PageHeader.vue';
import { Head } from '@inertiajs/vue3';
import MarketCreateForm from '../../Components/MarketCreateForm.vue';
import MarketPanel, { type Market } from '../../Components/MarketPanel.vue';

/** Admin → Cài đặt → Thị trường & tỷ giá (ADR-061). */
defineProps<{ baseUrl: string; markets: Market[]; countries: Option[]; currencies: Option[]; locales: Option[] }>();
</script>

<template>
    <div>
        <Head :title="t('extension::admin.settings_markets.title')" />
        <PageHeader :back-url="baseUrl" :title="t('extension::admin.settings_markets.title')" :subtitle="t('extension::admin.settings_markets.subtitle')" />
        <div class="mt-6 max-w-3xl space-y-6">
            <MarketPanel v-for="market in markets" :key="market.code" :market="market" :countries="countries" :currencies="currencies" :locales="locales" :base-url="baseUrl" />
            <MarketCreateForm :currencies="currencies" :locales="locales" :default-locale="locales[locales.length - 1]?.value ?? ''" :base-url="baseUrl" />
        </div>
    </div>
</template>
