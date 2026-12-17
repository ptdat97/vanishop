<script setup lang="ts">
/**
 * Chọn khoảng thời gian cho trang Tổng quan và báo cáo: nút preset (`ReportPeriod::PRESETS` do server dịch) và khoảng
 * tuỳ chọn hai ngày. Đổi kỳ = tải lại trang với `?preset=` (và `start`/`end` khi tuỳ chọn), giữ cuộn.
 */
import DateInput from '@admin/Components/DateInput.vue';
import { t } from '@admin/i18n';
import { secondaryButton } from '@admin/styles';
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    period: { preset: string; start: string; end: string };
    presets: Record<string, string>;
    error?: string;
}>();

const page = usePage();
const start = ref(props.period.start);
const end = ref(props.period.end);
watch(
    () => props.period,
    (period) => {
        start.value = period.start;
        end.value = period.end;
    },
);
const baseUrl = computed(() => page.url.split('?')[0]);
const active = (preset: string): string => (props.period.preset === preset ? 'border-slate-900 text-slate-900' : '');

function choose(preset: string): void {
    const query = preset === 'custom' ? { preset, start: start.value, end: end.value } : { preset };
    router.get(baseUrl.value, query, { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <div class="flex flex-wrap items-center gap-2" role="group" :aria-label="t('shared::admin.period_picker.period')">
        <button v-for="(label, preset) in presets" v-show="preset !== 'custom'" :key="preset" type="button" :class="[secondaryButton, active(String(preset))]" :aria-pressed="period.preset === preset" @click="choose(String(preset))">
            {{ label }}
        </button>
        <div class="w-40"><DateInput v-model="start" :aria-label="t('shared::admin.period_picker.from')" /></div>
        <span class="text-slate-400" aria-hidden="true">→</span>
        <div class="w-40"><DateInput v-model="end" :aria-label="t('shared::admin.period_picker.to')" /></div>
        <button type="button" :class="[secondaryButton, active('custom')]" :aria-pressed="period.preset === 'custom'" @click="choose('custom')">{{ t('shared::admin.period_picker.apply') }}</button>
        <span v-if="error" class="text-sm text-red-600">{{ error }}</span>
    </div>
</template>
