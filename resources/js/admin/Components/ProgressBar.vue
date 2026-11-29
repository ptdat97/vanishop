<script setup lang="ts">
defineProps<{ value: number; label: string }>();
</script>

<template>
    <div class="h-1.5 overflow-hidden rounded bg-slate-200" role="progressbar" :aria-valuenow="value" aria-valuemin="0" aria-valuemax="100" :aria-label="label">
        <div class="h-full bg-indigo-600 transition-[width]" :style="{ width: `${value}%` }" />
    </div>
</template>
