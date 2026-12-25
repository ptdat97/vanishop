<script setup lang="ts">
import AdminPanel from '@admin/Components/AdminPanel.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import { useAutoRefresh } from '@admin/autoRefresh';
import { t } from '@admin/i18n';
import InsightView from '@admin/Components/Insights/InsightView.vue';
import PeriodPicker from '@admin/Components/Insights/PeriodPicker.vue';
import type { InsightData } from '@admin/Components/Insights/types';
import { Deferred, Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    /** Tải sau khi trang hiện (`Inertia::defer`): chưa có thì vẽ khung chờ. */
    widgets?: Array<{
        key: string;
        label: string;
        width: number;
        plugin: string | null;
        data: InsightData;
    }>;
    /** "Việc cần làm" (0.3.101): hàng đợi có số đếm do module góp (slot vani.admin.dashboard.tasks). */
    tasks: Array<{ key: string; label: string; count: number; url: string; tone: 'warning' | 'danger' | 'info'; hint: string | null }>;
    /** Kỳ của các widget (`?preset=`, mặc định 7 ngày) và nhãn preset do server dịch. */
    period: { preset: string; start: string; end: string };
    presets: Record<string, string>;
}>();

// Số đếm "Việc cần làm" tự cập nhật (L153). Mất mạng hay máy chủ bận: bỏ qua, nhịp sau thử lại.
useAutoRefresh(() => router.reload({ only: ['tasks'], showProgress: false, onNetworkError: () => false, onHttpException: () => false }));

const waiting = computed(() => props.tasks.filter((task) => task.count > 0));
const idle = computed(() => props.tasks.filter((task) => task.count <= 0));
const toneClass: Record<string, string> = {
    warning: 'border-amber-300 bg-amber-50 text-amber-900',
    danger: 'border-red-300 bg-red-50 text-red-800',
    info: 'border-indigo-200 bg-indigo-50 text-indigo-900',
};

const span: Record<number, string> = {
    1: '',
    2: 'lg:col-span-2',
    3: 'sm:col-span-2 lg:col-span-3',
};
</script>

<template>
    <div>
        <Head :title="t('shared::admin.dashboard.overview')" />
        <PageHeader :title="t('shared::admin.dashboard.overview')" />
        <section v-if="tasks.length" class="mb-8" aria-labelledby="tasks-heading">
            <h2 id="tasks-heading" class="mb-3 flex items-baseline gap-2 font-semibold">
                {{ t('shared::admin.dashboard.do') }}
                <span class="text-sm font-normal text-slate-500">{{ waiting.length ? t('shared::admin.dashboard.pending_queues_have_work', { pending: waiting.length }) : t('shared::admin.dashboard.nothing_pending') }}</span>
            </h2>
            <div v-if="waiting.length" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                <Link
                    v-for="task in waiting"
                    :key="task.key"
                    :href="task.url"
                    class="flex flex-col rounded-lg border p-4 transition hover:shadow-sm"
                    :class="toneClass[task.tone] ?? toneClass.warning"
                    :data-task="task.key"
                >
                    <span class="text-2xl font-semibold tabular-nums">{{ task.count }}</span>
                    <span class="text-sm font-medium">{{ task.label }}</span>
                    <span v-if="task.hint" class="mt-1 text-xs opacity-75">{{ task.hint }}</span>
                </Link>
            </div>
            <details v-if="idle.length" class="mt-2 text-sm text-slate-600" data-idle-tasks>
                <summary class="w-fit cursor-pointer py-3 hover:text-slate-900">{{ t('shared::admin.dashboard.idle_queues', { count: idle.length }) }}</summary>
                <ul class="flex flex-wrap gap-2">
                    <li v-for="task in idle" :key="task.key">
                        <Link :href="task.url" class="inline-flex min-h-11 items-center rounded-md border border-slate-200 bg-white px-3 hover:border-slate-300 hover:text-slate-900" :data-task="task.key">{{ task.label }}</Link>
                    </li>
                </ul>
            </details>
        </section>
        <Deferred data="widgets">
            <template #fallback>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" role="status" :aria-label="t('shared::admin.dashboard.loading_widgets')" data-widgets-loading>
                    <div v-for="index in 6" :key="index" class="h-36 animate-pulse rounded-lg border border-slate-200 bg-white p-5">
                        <div class="h-3 w-1/3 rounded bg-slate-100" />
                        <div class="mt-4 h-7 w-1/2 rounded bg-slate-100" />
                        <div class="mt-6 h-8 rounded bg-slate-100" />
                    </div>
                </div>
            </template>
            <template #default="{ reloading }">
                <template v-if="widgets?.length">
                    <PeriodPicker :period="period" :presets="presets" class="mb-4" />
                    <div class="grid gap-4 transition-opacity sm:grid-cols-2 lg:grid-cols-3" :class="reloading ? 'opacity-60' : ''">
                        <AdminPanel v-for="widget in widgets" :key="widget.key" as="section" class="p-5" :class="span[widget.width]">
                            <h2 class="mb-3 text-sm font-medium text-slate-500">
                                {{ widget.label }}
                            </h2>
                            <InsightView :data="widget.data" />
                        </AdminPanel>
                    </div>
                </template>
                <p v-else-if="!tasks.length" class="text-sm text-slate-500">{{ t('shared::admin.dashboard.no_content_yet_enable_reports') }}</p>
            </template>
        </Deferred>
    </div>
</template>
