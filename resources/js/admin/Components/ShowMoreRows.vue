<script setup lang="ts">
import { t } from '@admin/i18n';
import { secondaryButton } from '@admin/styles';
import { useIntersectionObserver } from '@vueuse/core';
import { ref } from 'vue';

/** Cuối bảng vẽ dần (`useProgressiveRows`): cuộn gần tới thì tự vẽ thêm, hoặc bấm nút. Hết dòng thì không hiện. */
defineProps<{ count: number }>();
const emit = defineEmits<{ more: [] }>();

const root = ref<HTMLElement | null>(null);
useIntersectionObserver(root, ([entry]) => entry?.isIntersecting && emit('more'), { rootMargin: '400px' });
</script>

<template>
    <div v-if="count" ref="root" class="mt-3 text-center" data-more-rows>
        <button type="button" :class="secondaryButton" @click="emit('more')">{{ t('shared::admin.show_more_rows.more', { count }) }}</button>
    </div>
</template>
