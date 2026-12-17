<script setup lang="ts">
import { t } from '@admin/i18n';
</script>

<template>
    <div class="h-40 animate-pulse rounded bg-slate-100" role="status" :aria-label="t('shared::admin.insights.chart_loading')" />
</template>
