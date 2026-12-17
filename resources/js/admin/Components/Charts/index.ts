import { defineAsyncComponent } from 'vue';
import ChartSkeleton from './ChartSkeleton.vue';

/** `AdminChart` nạp lười: chunk ECharts chỉ tải ở trang có biểu đồ (ngân sách JS Admin, ADR-058). */
export const AdminChart = defineAsyncComponent({
    loader: () => import('./AdminChart.vue'),
    loadingComponent: ChartSkeleton,
    delay: 0,
});
