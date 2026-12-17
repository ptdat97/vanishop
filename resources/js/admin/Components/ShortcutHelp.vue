<script setup lang="ts">
/**
 * Bảng "Phím tắt" (phím `?`): liệt kê phím tắt đang có hiệu lực — chung cho Admin và của trang đang mở. Gắn trong `AdminLayout`.
 */
import Dialog from '@admin/Components/Dialog.vue';
import { t } from '@admin/i18n';
import { comboLabel } from '@admin/shortcuts';
import { isMac, shortcuts, useShortcut } from '@admin/useShortcut';
import { computed, ref } from 'vue';

const open = ref(false);
const mac = isMac();

useShortcut('?', () => (open.value = true), { label: t('shared::admin.shortcuts.show_help'), group: 'general' });

const groups = computed(() =>
    (['general', 'page'] as const)
        .map((group) => ({
            key: group,
            label: t(`shared::admin.shortcuts.group_${group}`),
            // Trùng tổ hợp: chỉ giữ phím đăng ký sau (cái đang có hiệu lực).
            items: [...new Map(shortcuts.filter((shortcut) => shortcut.group === group).map((shortcut) => [shortcut.combo, shortcut])).values()],
        }))
        .filter((group) => group.items.length > 0),
);
</script>

<template>
    <Dialog v-model:open="open" :title="t('shared::admin.shortcuts.title')">
        <section v-for="group in groups" :key="group.key" class="mb-4 last:mb-0">
            <h3 class="mb-2 text-[11px] font-medium tracking-[0.08em] text-slate-500 uppercase">{{ group.label }}</h3>
            <dl class="divide-y divide-slate-100 rounded border border-slate-200 bg-white">
                <div v-for="shortcut in group.items" :key="shortcut.id" class="flex items-center justify-between gap-4 px-3 py-2 text-sm">
                    <dt class="text-slate-700">{{ shortcut.label }}</dt>
                    <dd><kbd class="rounded border border-slate-300 bg-slate-50 px-1.5 py-0.5 font-sans text-xs text-slate-700">{{ comboLabel(shortcut.combo, mac) }}</kbd></dd>
                </div>
            </dl>
        </section>
    </Dialog>
</template>
