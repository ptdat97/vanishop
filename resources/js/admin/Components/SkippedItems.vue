<script setup lang="ts">
import { groupSkipped, type SkippedItem } from '@admin/bulkResult';
import { computed } from 'vue';

/** Mục bị bỏ qua của thao tác hàng loạt, gom theo lý do; mỗi mục mở ở tab mới. */
const props = defineProps<{ items: SkippedItem[] }>();
const groups = computed(() => groupSkipped(props.items));
</script>

<template>
    <div class="space-y-4 text-sm">
        <section v-for="group in groups" :key="group.reason" class="rounded-md border border-slate-200 bg-white p-3">
            <h3 class="font-medium text-slate-900">{{ group.reason }}</h3>
            <ul class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                <li v-for="(item, index) in group.items" :key="index">
                    <a v-if="item.url" :href="item.url" target="_blank" rel="noopener" class="text-indigo-700 hover:underline">{{ item.label }}</a>
                    <span v-else>{{ item.label }}</span>
                </li>
            </ul>
        </section>
    </div>
</template>
