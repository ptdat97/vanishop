<script setup lang="ts">
import { t } from '@admin/i18n';
import PageHeader from '@admin/Components/PageHeader.vue';
import Select from '@admin/Components/Select.vue';
import { secondaryButton } from '@admin/styles';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import SettingGroupIcon from '../../Components/SettingGroupIcon.vue';
import SettingsForm, { type SettingField } from '../../Components/SettingsForm.vue';

type NavLink = { code: string; title: string; url: string; icon: string };

/**
 * Một nhóm của Cài đặt hệ thống (`core`). Cột trái chuyển nhanh giữa các nhóm (điện thoại: ô chọn). Cấu hình plugin
 * nằm ở trang riêng của plugin.
 */
const props = defineProps<{
    baseUrl: string;
    action: string;
    namespace: string;
    section: { code: string; title: string; url: string; description: string; icon: string };
    fields: SettingField[];
    active: string;
    actions: { label: string; url: string }[];
    nav: { system: NavLink[] };
}>();

// Điện thoại: một ô chọn nhóm.
const mobileOptions = computed(() => props.nav.system.map((link) => ({ value: link.code, label: link.title })));
// Nút thao tác của nhóm (vd. "Gửi email thử"): POST, kết quả hiện qua toast. Lưu form trước rồi mới thử.
const running = ref<string | null>(null);
function runAction(url: string): void {
    running.value = url;
    router.post(url, {}, { preserveScroll: true, onFinish: () => (running.value = null) });
}

function go(code: string | null): void {
    const link = props.nav.system.find((item) => item.code === code);
    if (link) router.visit(link.url);
}

const linkClass = (active: boolean): string =>
    `flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition ${active ? 'bg-indigo-50 font-medium text-indigo-700' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'}`;
</script>

<template>
    <div>
        <Head :title="t('extension::admin.settings_show.settings_title', { title: section.title })" />
        <PageHeader :title="section.title" :subtitle="section.description">
            <Link :href="baseUrl" :class="secondaryButton">{{ t('extension::admin.settings_show.back_list') }}</Link>
        </PageHeader>

        <div class="grid gap-6 lg:grid-cols-[15rem_minmax(0,1fr)]">
            <nav :aria-label="t('extension::admin.settings_show.settings_navigation')" data-settings-nav>
                <div class="lg:hidden">
                    <Select
                        :model-value="active"
                        :options="mobileOptions"
                        :aria-label="t('extension::admin.settings_show.settings_navigation')"
                        @update:model-value="go"
                    />
                </div>
                <div class="hidden space-y-5 lg:sticky lg:top-[calc(var(--admin-topbar-height,0px)+1rem)] lg:block">
                    <div v-if="nav.system.length">
                        <p class="mb-1 px-3 text-xs font-semibold uppercase tracking-wide text-slate-400">{{ t('extension::admin.settings_index.system_settings') }}</p>
                        <ul class="space-y-0.5">
                            <li v-for="link in nav.system" :key="link.code">
                                <Link :href="link.url" :class="linkClass(link.code === active)" :aria-current="link.code === active ? 'page' : undefined">
                                    <SettingGroupIcon :name="link.icon" />
                                    {{ link.title }}
                                </Link>
                            </li>
                        </ul>
                    </div>
                </div>
            </nav>

            <div class="min-w-0 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-slate-500">{{ t('extension::admin.settings_show.leave_empty_use_default_value') }}</p>
                    <div v-if="actions.length" class="flex flex-wrap gap-2" data-settings-actions>
                        <button
                            v-for="action in actions"
                            :key="action.url"
                            type="button"
                            :class="secondaryButton"
                            :disabled="running !== null"
                            :title="t('extension::admin.settings_show.save_before_action')"
                            @click="runAction(action.url)"
                        >
                            {{ action.label }}
                        </button>
                    </div>
                </div>
                <!-- key: phòng khi chuyển trang giữ state (preserveState) — form luôn theo nhóm đang mở. -->
                <SettingsForm :key="active" :action="action" :namespace="namespace" :fields="fields" />
            </div>
        </div>
    </div>
</template>
