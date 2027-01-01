<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { useElementSize } from '@vueuse/core';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { t } from '@admin/i18n';
import { comboLabel } from '@admin/shortcuts';
import { isMac } from '@admin/useShortcut';
import AdminButton from '../Components/AdminButton.vue';
import CommandPalette from '../Components/CommandPalette.vue';
import ConfirmDialog from '../Components/ConfirmDialog.vue';
import Icon, { type IconName } from '../Components/Icon.vue';
import LocaleSwitcher from '../Components/LocaleSwitcher.vue';
import ModuleTabs from '../Components/ModuleTabs.vue';
import ShortcutHelp from '../Components/ShortcutHelp.vue';
import Toaster from '../Components/Toaster.vue';
import BulkResultDialog from '../Components/BulkResultDialog.vue';
import type { NavigationItem, SharedProps } from '../types';

type NavigationEntry = { type: 'link'; icon: IconName; item: NavigationItem } | { type: 'group'; key: string; label: string; icon: IconName; items: NavigationItem[] };

/** Biểu tượng mục cấp 1: theo khoá nhóm, hoặc khoá mục không thuộc nhóm. Plugin luôn nằm trong một nhóm nên không cần khai. */
const ICONS: Record<string, IconName> = {
    dashboard: 'layout-dashboard',
    sales: 'shopping-bag',
    catalog: 'shirt',
    customers: 'users',
    marketing: 'megaphone',
    reports: 'chart-column',
    content: 'palette',
    plugins: 'puzzle',
    system: 'server-cog',
    settings: 'settings',
    guide: 'book-open',
};
const FALLBACK_ICON: IconName = 'blocks';

const OPEN_GROUPS_KEY = 'vani.admin.navigation.open';

const page = usePage<SharedProps>();
const staff = computed(() => page.props.auth.staff);
const mobileNavigationOpen = ref(false);
const isMobileViewport = ref(false);
const mobileNavigationButton = ref<HTMLButtonElement | null>(null);
const navigationAside = ref<HTMLElement | null>(null);
const topbar = ref<HTMLElement | null>(null);
const { height: topbarHeight } = useElementSize(topbar, undefined, { box: 'border-box' });
let mobileViewportQuery: MediaQueryList | null = null;

/**
 * Sidebar dạng accordion: server đã xếp mục theo thứ tự, mục cùng nhóm đi liền nhau; nhóm chỉ có
 * một mục hiện như link thường, giữ biểu tượng của nhóm.
 */
const entries = computed<NavigationEntry[]>(() => {
    const labels = Object.fromEntries((page.props.navigationGroups ?? []).map((group) => [group.key, group.label]));
    const result: NavigationEntry[] = [];
    const groups: Record<string, Extract<NavigationEntry, { type: 'group' }>> = {};
    for (const item of page.props.navigation) {
        if (item.group === null || labels[item.group] === undefined) {
            result.push({ type: 'link', icon: ICONS[item.key] ?? FALLBACK_ICON, item });
            continue;
        }
        if (groups[item.group] === undefined) {
            groups[item.group] = { type: 'group', key: item.group, label: labels[item.group], icon: ICONS[item.group] ?? FALLBACK_ICON, items: [] };
            result.push(groups[item.group]);
        }
        groups[item.group].items.push(item);
    }

    return result.map((entry) => (entry.type === 'group' && entry.items.length === 1 ? { type: 'link', icon: entry.icon, item: entry.items[0] } : entry));
});

function readOpenGroups(): string[] {
    try {
        const stored = JSON.parse(window.localStorage.getItem(OPEN_GROUPS_KEY) ?? '[]');
        return Array.isArray(stored) ? stored.filter((key): key is string => typeof key === 'string') : [];
    } catch {
        return [];
    }
}

const openGroups = ref<string[]>(readOpenGroups());

function isGroupOpen(key: string): boolean {
    return openGroups.value.includes(key);
}

function toggleGroup(key: string): void {
    openGroups.value = isGroupOpen(key) ? openGroups.value.filter((open) => open !== key) : [...openGroups.value, key];
    try {
        window.localStorage.setItem(OPEN_GROUPS_KEY, JSON.stringify(openGroups.value));
    } catch {
        // Không lưu được (chế độ riêng tư) — vẫn mở/đóng trong phiên hiện tại.
    }
}

async function openMobileNavigation(): Promise<void> {
    mobileNavigationOpen.value = true;
    await nextTick();
    navigationAside.value?.querySelector<HTMLElement>('a, button')?.focus();
}

function closeMobileNavigation(): void {
    if (!mobileNavigationOpen.value) {
        return;
    }

    mobileNavigationOpen.value = false;
    void nextTick(() => mobileNavigationButton.value?.focus());
}

function handleViewportChange(event: MediaQueryListEvent): void {
    isMobileViewport.value = event.matches;
    if (!event.matches) {
        mobileNavigationOpen.value = false;
    }
}

function trapMobileNavigationFocus(event: KeyboardEvent): void {
    if (!mobileNavigationOpen.value || event.key !== 'Tab') {
        return;
    }

    const focusable = navigationAside.value?.querySelectorAll<HTMLElement>('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])');
    const visibleFocusable = [...(focusable ?? [])].filter((element) => element.offsetParent !== null);
    const first = visibleFocusable[0];
    const last = visibleFocusable[visibleFocusable.length - 1];

    if (!first || !last) {
        event.preventDefault();
        return;
    }

    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}

onMounted(() => {
    mobileViewportQuery = window.matchMedia('(max-width: 767px)');
    isMobileViewport.value = mobileViewportQuery.matches;
    mobileViewportQuery.addEventListener('change', handleViewportChange);
});

onBeforeUnmount(() => {
    mobileViewportQuery?.removeEventListener('change', handleViewportChange);
});

// Nhóm chứa trang đang xem luôn mở khi điều hướng tới.
watch(
    () => page.url,
    () => {
        closeMobileNavigation();
        for (const entry of entries.value) {
            if (entry.type === 'group' && !isGroupOpen(entry.key) && entry.items.some((item) => isCurrent(item.key, item.url))) {
                openGroups.value = [...openGroups.value, entry.key];
            }
        }
    },
    { immediate: true },
);

const moduleTabs = computed(() => page.props.navigationTabs?.tabs ?? []);

function isCurrent(key: string, url: string): boolean {
    const path = new URL(url, window.location.origin).pathname;
    const current = page.url.split('?')[0];
    const tabMenu = page.props.navigationTabs?.menu ?? null;
    if (tabMenu !== null) {
        return tabMenu === key;
    }

    return current === path
        || (key !== 'dashboard' && key !== 'plugins' && current.startsWith(path + '/'));
}

const paletteOpen = ref(false);
const paletteKeys = comboLabel('mod+k', isMac());

function logout(): void {
    if (page.props.urls.logout) {
        router.post(page.props.urls.logout);
    }
}
</script>

<template>
    <div class="flex min-h-screen">
        <button
            v-if="mobileNavigationOpen"
            type="button"
            class="fixed inset-0 z-40 bg-slate-950/50 md:hidden"
            :aria-label="t('shared::admin.layout.close_navigation')"
            @click="closeMobileNavigation"
        />
        <aside
            id="admin-navigation"
            ref="navigationAside"
            class="fixed inset-y-0 left-0 z-50 h-dvh w-64 shrink-0 overflow-y-auto border-r border-slate-200 bg-white text-slate-700 transition-transform md:sticky md:top-0 md:translate-x-0"
            :class="mobileNavigationOpen ? 'translate-x-0' : '-translate-x-full'"
            :role="isMobileViewport && mobileNavigationOpen ? 'dialog' : undefined"
            :aria-modal="isMobileViewport && mobileNavigationOpen ? 'true' : undefined"
            :aria-hidden="isMobileViewport && !mobileNavigationOpen ? 'true' : undefined"
            :inert="isMobileViewport && !mobileNavigationOpen"
            :aria-label="t('shared::admin.layout.navigation')"
            @keydown.esc.stop.prevent="closeMobileNavigation"
            @keydown.tab="trapMobileNavigationFocus"
        >
            <div class="flex min-h-[69px] items-center justify-between border-b border-slate-200 px-5 py-3">
                <img v-if="page.props.app.logo" :src="page.props.app.logo" :alt="page.props.app.name" class="max-h-10 max-w-40 object-contain object-left" />
                <div v-else class="font-display text-lg font-semibold text-slate-900">{{ page.props.app.name }}</div>
                <button v-if="mobileNavigationOpen" type="button" class="rounded-md px-2 py-1 text-slate-500 hover:bg-slate-100 hover:text-slate-900 md:hidden" 
                    :aria-label="t('shared::admin.layout.close_menu')" @click="closeMobileNavigation">
                    {{ t('shared::admin.layout.close') }}
                </button>
            </div>
            <nav class="flex flex-col gap-0.5 px-3 py-4">
                <template v-for="entry in entries" :key="entry.type === 'link' ? entry.item.key : `group-${entry.key}`">
                    <Link
                        v-if="entry.type === 'link'"
                        :href="entry.item.url"
                        class="group flex items-center gap-3 rounded-md px-3 py-2 text-sm transition-colors"
                        :class="isCurrent(entry.item.key, entry.item.url) ? 'bg-indigo-50 font-medium text-indigo-700 no-underline' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900'"
                        :aria-current="isCurrent(entry.item.key, entry.item.url) ? 'page' : undefined"
                        @click="closeMobileNavigation"
                    >
                        <Icon :name="entry.icon" class="size-4.5 shrink-0" :class="isCurrent(entry.item.key, entry.item.url) ? 'text-indigo-600' : 'text-slate-500 group-hover:text-slate-700'" />
                        <span class="min-w-0">{{ entry.item.label }}</span>
                    </Link>
                    <div v-else>
                        <button
                            type="button"
                            class="group flex w-full items-center gap-3 rounded-md px-3 py-2 text-left text-sm transition-colors"
                            :class="entry.items.some((item) => isCurrent(item.key, item.url)) ? 'font-medium text-slate-900 hover:bg-slate-100' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900'"
                            :aria-expanded="isGroupOpen(entry.key)"
                            :aria-controls="`nav-group-${entry.key}`"
                            @click="toggleGroup(entry.key)"
                        >
                            <Icon :name="entry.icon" class="size-4.5 shrink-0" :class="entry.items.some((item) => isCurrent(item.key, item.url)) ? 'text-indigo-600' : 'text-slate-500 group-hover:text-slate-700'" />
                            <span class="min-w-0 flex-1">{{ entry.label }}</span>
                            <Icon name="chevron-right" class="size-4 shrink-0 text-slate-400 transition-transform" :class="isGroupOpen(entry.key) ? 'rotate-90' : ''" />
                        </button>
                        <div v-show="isGroupOpen(entry.key)" :id="`nav-group-${entry.key}`" class="mt-0.5 mb-1 ml-5.5 flex flex-col gap-0.5 border-l border-slate-200 pl-2">
                            <Link
                                v-for="item in entry.items"
                                :key="item.key"
                                :href="item.url"
                                class="rounded-md px-3 py-1.5 text-sm transition-colors"
                                :class="isCurrent(item.key, item.url) ? 'bg-indigo-50 font-medium text-indigo-700 no-underline' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'"
                                :aria-current="isCurrent(item.key, item.url) ? 'page' : undefined"
                                @click="closeMobileNavigation"
                            >
                                {{ item.label }}
                            </Link>
                        </div>
                    </div>
                </template>
            </nav>
            <div class="space-y-3 border-t border-slate-200 px-5 py-4 text-sm md:hidden" data-mobile-account>
                <LocaleSwitcher />
                <a href="/" target="_blank" rel="noopener noreferrer" class="block text-slate-600 hover:text-slate-900">{{ t('shared::admin.layout.view_store') }}</a>
                <Link v-if="page.props.urls.profile" :href="page.props.urls.profile" class="block text-slate-600 hover:text-slate-900" @click="closeMobileNavigation">{{ staff?.name }}</Link>
                <span v-else class="block text-slate-500">{{ staff?.name }}</span>
                <button type="button" class="text-slate-600 hover:text-slate-900" @click="logout">{{ t('shared::admin.layout.sign_out') }}</button>
            </div>
        </aside>
        <div class="flex min-w-0 flex-1 flex-col">
            <header ref="topbar" class="sticky top-0 z-30 flex items-center justify-between gap-4 border-b border-slate-200 bg-white/95 px-4 py-3 text-sm backdrop-blur max-md:gap-2 sm:px-8 md:justify-end" data-admin-topbar>
                <button
                    ref="mobileNavigationButton"
                    type="button"
                    class="rounded-md border border-slate-300 px-3 py-2 text-slate-700 hover:border-slate-400 hover:bg-slate-50 md:hidden"
                    aria-controls="admin-navigation"
                    :aria-expanded="mobileNavigationOpen"
                    @click="openMobileNavigation"
                >
                    {{ t('shared::admin.layout.open_menu') }}
                </button>
                <button
                    type="button"
                    class="flex items-center gap-3 rounded-md border border-slate-300 bg-slate-50 px-3 py-1.5 text-slate-500 hover:border-slate-400 hover:text-slate-900 max-md:flex-1 max-md:py-2 md:mr-auto md:min-w-64"
                    data-open-command-palette
                    @click="paletteOpen = true"
                >
                    <span>{{ t('shared::admin.command_palette.open') }}</span>
                    <kbd class="ml-auto rounded border border-slate-200 bg-slate-50 px-1.5 font-sans text-xs max-md:hidden" aria-hidden="true">{{ paletteKeys }}</kbd>
                </button>
                <!-- Điện thoại: ngôn ngữ, cửa hàng, tài khoản nằm cuối menu trượt (thanh đầu chỉ còn một dòng). -->
                <div class="flex min-w-0 items-center justify-end gap-4 max-md:hidden">
                    <LocaleSwitcher />
                    <a href="/" target="_blank" rel="noopener noreferrer" class="text-slate-600 hover:text-slate-900">{{ t('shared::admin.layout.view_store') }}</a>
                    <Link v-if="page.props.urls.profile" :href="page.props.urls.profile" class="text-slate-600 hover:text-slate-900">{{ staff?.name }}</Link>
                    <span v-else class="text-slate-600">{{ staff?.name }}</span>
                    <AdminButton variant="muted" @click="logout">{{ t('shared::admin.layout.sign_out') }}</AdminButton>
                </div>
            </header>
            <main class="mx-auto w-full max-w-[1440px] flex-1 px-4 py-6 sm:px-8 sm:py-8" :style="{ '--admin-topbar-height': `${topbarHeight}px` }">
                <ModuleTabs v-if="moduleTabs.length > 1" :tabs="moduleTabs" />
                <slot />
            </main>
        </div>
        <Toaster />
        <BulkResultDialog />
        <ConfirmDialog />
        <CommandPalette v-model:open="paletteOpen" />
        <ShortcutHelp />
    </div>
</template>
