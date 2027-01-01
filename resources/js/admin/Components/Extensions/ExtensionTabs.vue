<script setup lang="ts">
import AdminPanel from '@admin/Components/AdminPanel.vue';
import { t } from '@admin/i18n';
import type { ExtensionDetail } from '@admin/types';
import { ref } from 'vue';

/** Tab do plugin khai báo trên trang chi tiết (dòng nhãn/giá trị). */
const props = defineProps<{ tabs: ExtensionDetail['tabs'] }>();
const active = ref(props.tabs[0]?.key ?? '');
</script>

<template>
    <AdminPanel as="section" v-if="tabs.length">
        <nav class="flex gap-1 border-b border-slate-100 px-2" role="tablist">
            <button v-for="tab in tabs" :key="tab.key" type="button" role="tab" :aria-selected="active === tab.key" class="px-3 py-2 text-sm" :class="active === tab.key ? 'border-b-2 border-indigo-600 font-medium text-indigo-700' : 'text-slate-500 hover:text-slate-900'" @click="active = tab.key">
                {{ tab.label }}
            </button>
        </nav>
        <template v-for="tab in tabs" :key="tab.key">
            <dl v-show="active === tab.key" class="space-y-1 p-4 text-sm" role="tabpanel">
                <div v-for="(row, index) in tab.rows" :key="index" class="flex justify-between gap-3"><dt class="text-slate-500">{{ row.label }}</dt><dd class="text-right">{{ row.value }}</dd></div>
                <p v-if="!tab.rows.length" class="text-slate-500">{{ t('shared::admin.extensions_extension_tabs.no_data_yet') }}</p>
            </dl>
        </template>
    </AdminPanel>
</template>
