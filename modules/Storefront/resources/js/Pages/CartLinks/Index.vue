<script setup lang="ts">
import { copyText } from '@admin/clipboard';
import AdminPanel from '@admin/Components/AdminPanel.vue';
import Combobox from '@admin/Components/Combobox.vue';
import FormField from '@admin/Components/FormField.vue';
import Icon from '@admin/Components/Icon.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import { getJson, HttpError, postJson } from '@admin/http';
import { t } from '@admin/i18n';
import { inputClass, primaryButton, secondaryButton } from '@admin/styles';
import { toast } from '@admin/toast';
import type { Option } from '@admin/types';
import { Head } from '@inertiajs/vue3';
import { computed, nextTick, onUnmounted, reactive, ref, watch } from 'vue';

type Match = { variant_id: number; sku: string; name: string };
type Item = Match & { quantity: number };
type Preview = {
    url: string;
    items: Array<{ variant_id: number; quantity: number; line_total: string | null; issue: string | null }>;
    subtotal: string;
    voucher_problem: string | null;
};

const props = defineProps<{ searchUrl: string; previewUrl: string; maxItems: number }>();

const picked = ref('');
const matches = new Map<string, Match>();
const link = reactive({ items: [] as Item[], voucher: '' });
const preview = ref<Preview | null>(null);
const error = ref('');

async function search(term: string): Promise<Option[]> {
    if (term.trim().length < 2) return [];
    const { data } = await getJson<{ data: Match[] }>(props.searchUrl, { q: term.trim() });

    return data.map((match) => {
        matches.set(String(match.variant_id), match);

        return { value: String(match.variant_id), label: `${match.sku} — ${match.name}` };
    });
}

function add(option: Option): void {
    const match = matches.get(String(option.value));
    // Chờ ô nhận xong lựa chọn rồi mới xoá, nếu không ô vẫn giữ tên món vừa chọn.
    void nextTick(() => (picked.value = ''));
    if (!match) return;
    const existing = link.items.find((item) => item.variant_id === match.variant_id);
    if (existing) existing.quantity++;
    else if (link.items.length < props.maxItems) link.items.push({ ...match, quantity: 1 });
    else toast(t('storefront::admin.cart_links.limit', { max: props.maxItems }), 'error');
}

function remove(item: Item): void {
    link.items.splice(link.items.indexOf(item), 1);
}

function startOver(): void {
    link.items = [];
    link.voucher = '';
}

const ready = computed(() => link.items.length > 0 && link.items.every((item) => Number.isInteger(item.quantity) && item.quantity >= 1 && item.quantity <= 999));
const rows = computed(() => link.items.map((item) => ({ item, checked: preview.value?.items.find((line) => line.variant_id === item.variant_id) })));

// Link và số tiền do server dựng lại sau mỗi lần sửa; link cũ bỏ ngay để không chép nhầm, câu trả lời đến muộn thì bỏ qua.
let timer: ReturnType<typeof setTimeout> | undefined;
let latest = 0;
function refresh(delay = 300): void {
    clearTimeout(timer);
    const current = ++latest;
    preview.value = null;
    error.value = '';
    if (!ready.value) return;
    timer = setTimeout(async () => {
        try {
            const result = await postJson<Preview>(props.previewUrl, { items: link.items.map(({ variant_id, quantity }) => ({ variant_id, quantity })), voucher: link.voucher.trim() || null });
            if (current === latest) preview.value = result;
        } catch (failure) {
            if (current === latest) error.value = failure instanceof HttpError ? failure.message : t('storefront::admin.cart_links.failed');
        }
    }, delay);
}
watch(link, () => refresh(), { deep: true });
onUnmounted(() => {
    clearTimeout(timer);
    latest++;
});

async function copy(): Promise<void> {
    if (!preview.value) return;
    if (await copyText(preview.value.url)) toast(t('storefront::admin.cart_links.copied'));
    else toast(t('storefront::admin.cart_links.copy_failed'), 'error');
}
</script>

<template>
    <div>
        <Head :title="t('storefront::admin.cart_links.title')" />
        <PageHeader :title="t('storefront::admin.cart_links.title')" :subtitle="t('storefront::admin.cart_links.intro')">
            <button v-if="link.items.length" type="button" :class="secondaryButton" @click="startOver">{{ t('storefront::admin.cart_links.start_over') }}</button>
        </PageHeader>

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_24rem]">
            <AdminPanel class="p-4">
                <h2 class="mb-3 font-semibold">{{ t('storefront::admin.cart_links.items') }}</h2>
                <div class="space-y-4">
                    <Combobox v-model="picked" :search="search" :placeholder="t('storefront::admin.cart_links.search')" :aria-label="t('storefront::admin.cart_links.search_label')"
                        :empty-text="t('storefront::admin.cart_links.none_found')" data-cart-link-search @select="add" />
                    <p v-if="!rows.length" class="text-sm text-slate-500">{{ t('storefront::admin.cart_links.empty') }}</p>
                    <ul v-else class="divide-y divide-slate-100 rounded-md border border-slate-200 text-sm" role="list">
                        <li v-for="{ item, checked } in rows" :key="item.variant_id" class="flex flex-wrap items-center gap-x-3 gap-y-2 p-3" :data-link-item="item.sku">
                            <div class="min-w-40 flex-1">
                                {{ item.name }}
                                <div class="font-mono text-xs text-slate-500">{{ item.sku }}</div>
                                <div v-if="checked?.issue" class="text-xs text-red-600">{{ checked.issue }}</div>
                            </div>
                            <div class="text-right tabular-nums">{{ checked?.line_total ?? '—' }}</div>
                            <input v-model.number="item.quantity" type="number" min="1" max="999" step="1" required :class="[inputClass, 'w-20 text-right tabular-nums']"
                                :aria-label="t('storefront::admin.cart_links.quantity', { sku: item.sku })" />
                            <button type="button" class="flex size-9 items-center justify-center rounded-md text-slate-500 hover:bg-slate-100 hover:text-red-600"
                                :aria-label="t('storefront::admin.cart_links.remove', { sku: item.sku })" @click="remove(item)">
                                <Icon name="x" class="size-4" />
                            </button>
                        </li>
                    </ul>
                </div>
            </AdminPanel>

            <AdminPanel class="p-4">
                <h2 class="mb-3 font-semibold">{{ t('storefront::admin.cart_links.link') }}</h2>
                <div class="space-y-4 text-sm">
                    <FormField :label="t('storefront::admin.cart_links.voucher')" :hint="t('storefront::admin.cart_links.voucher_hint')">
                        <input v-model="link.voucher" :class="inputClass" maxlength="64" autocomplete="off" data-cart-link-voucher />
                    </FormField>
                    <template v-if="preview && link.voucher.trim()">
                        <p v-if="preview.voucher_problem" class="text-amber-700" role="alert">{{ t('storefront::admin.cart_links.voucher_problem', { reason: preview.voucher_problem }) }}</p>
                        <p v-else class="text-emerald-700">{{ t('storefront::admin.cart_links.voucher_ok') }}</p>
                    </template>
                    <div v-if="error" class="flex flex-wrap items-center gap-3 text-red-600" role="alert">
                        {{ error }}
                        <button type="button" :class="secondaryButton" @click="refresh(0)">{{ t('storefront::admin.cart_links.retry') }}</button>
                    </div>
                    <template v-if="preview">
                        <p class="flex justify-between gap-3"><span class="text-slate-500">{{ t('storefront::admin.cart_links.subtotal') }}</span><strong class="shrink-0 tabular-nums">{{ preview.subtotal }}</strong></p>
                        <input :value="preview.url" :class="inputClass" readonly :aria-label="t('storefront::admin.cart_links.link')" data-cart-link-url @focus="($event.target as HTMLInputElement).select()" />
                    </template>
                    <div class="flex gap-2">
                        <button type="button" :class="primaryButton" :disabled="!preview" data-cart-link-copy @click="copy">{{ t('storefront::admin.cart_links.copy') }}</button>
                        <a v-if="preview" :href="preview.url" target="_blank" rel="noopener" :class="secondaryButton">{{ t('storefront::admin.cart_links.open') }}</a>
                    </div>
                    <p class="text-xs text-slate-500">{{ t('storefront::admin.cart_links.price_note') }}</p>
                </div>
            </AdminPanel>
        </div>
    </div>
</template>
