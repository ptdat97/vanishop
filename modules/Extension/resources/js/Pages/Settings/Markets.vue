<script setup lang="ts">
import { t } from '@admin/i18n';
import PageHeader from '@admin/Components/PageHeader.vue';
import { Head } from '@inertiajs/vue3';
import MarketPanel, { type Market } from '../../Components/MarketPanel.vue';

/** Admin → Cài đặt → Thị trường & tỷ giá (ADR-061). */
defineProps<{ baseUrl: string; markets: Market[]; countries: { value: string; label: string }[] }>();
</script>

<template>
    <div>
        <Head :title="t('extension::admin.settings_markets.title')" />
        <PageHeader :back-url="baseUrl" :title="t('extension::admin.settings_markets.title')" :subtitle="t('extension::admin.settings_markets.subtitle')" />
        <div class="mt-6 max-w-3xl space-y-6">
            <MarketPanel v-for="market in markets" :key="market.code" :market="market" :countries="countries" :base-url="baseUrl" />
        </div>
    </div>
</template>
