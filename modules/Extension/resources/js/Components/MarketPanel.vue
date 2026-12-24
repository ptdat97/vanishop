<script setup lang="ts">
import { confirmAction } from '@admin/confirm';
import { useAdminForm } from '@admin/forms';
import { t } from '@admin/i18n';
import { useMoneyRules } from '@admin/money';
import { parseDecimalInput } from '@admin/moneyInput';
import type { Option } from '@admin/types';
import AdminPanel from '@admin/Components/AdminPanel.vue';
import FormField from '@admin/Components/FormField.vue';
import Combobox from '@admin/Components/Combobox.vue';
import MultiSelect from '@admin/Components/MultiSelect.vue';
import Select from '@admin/Components/Select.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { dangerButton, inputClass, primaryButton, secondaryButton } from '@admin/styles';
import { router } from '@inertiajs/vue3';
import { computed } from 'vue';

export interface Market {
    code: string;
    currency: string;
    locale: string;
    locale_label: string;
    locale_supported: boolean;
    is_locale_default: boolean;
    can_prefer: boolean;
    countries: string[];
    country_names: string[];
    is_default: boolean;
    is_active: boolean;
    needs_rate: boolean;
    rates: { amount: string; effective_at: string }[];
}

/** Một thị trường: thị trường mặc định chỉ xem; thị trường khác chọn nước, tiền tệ, ngôn ngữ, bật/tắt, nhập tỷ giá và xoá. */
const props = defineProps<{ market: Market; countries: Option[]; currencies: Option[]; locales: Option[]; baseUrl: string }>();

const url = `${props.baseUrl}/markets/${props.market.code}`;
const { form, save } = useAdminForm<{ countries: string[]; is_active: boolean; currency: string; locale: string }>({
    countries: [...props.market.countries],
    is_active: props.market.is_active,
    currency: props.market.currency,
    locale: props.market.locale,
});
const { form: rateForm, save: saveRate } = useAdminForm<{ amount: string }>({ amount: '' });
const storeMoney = useMoneyRules();

const NAMES_IN_TITLE = 3;
const title = computed(() => {
    const names = props.market.country_names;
    if (props.market.is_default) return t('extension::admin.settings_markets.home_market');
    if (!names.length) return t('extension::admin.settings_markets.no_countries');
    const shown = names.slice(0, NAMES_IN_TITLE).join(', ');

    return names.length > NAMES_IN_TITLE ? t('extension::admin.settings_markets.more_countries', { names: shown, count: names.length - NAMES_IN_TITLE }) : shown;
});
/** Ngôn ngữ đang lưu có thể chưa bật ở cửa hàng: vẫn hiện để nhân viên thấy và đổi. */
const localeOptions = computed(() =>
    props.locales.some((locale) => locale.value === props.market.locale) ? props.locales : [...props.locales, { value: props.market.locale, label: props.market.locale_label }],
);

const addRate = (): void => {
    rateForm.transform((data) => ({ amount: parseDecimalInput(data.amount, storeMoney.value) ?? data.amount }));
    saveRate('post', `${url}/rates`, { preserveScroll: true, preserveState: true, onSuccess: () => rateForm.reset() });
};
/** Chỉ gửi ngôn ngữ, tiền tệ khi đổi: ngôn ngữ chưa bật ở cửa hàng không chặn việc sửa danh sách nước. */
const saveMarket = (): void => {
    form.transform(({ currency, locale, ...data }) => ({ ...data, ...(currency === props.market.currency ? {} : { currency }), ...(locale === props.market.locale ? {} : { locale }) }));
    save('put', url);
};
const prefer = (): void => router.post(`${url}/prefer`, {}, { preserveScroll: true });
async function remove(): Promise<void> {
    const answer = await confirmAction({
        title: t('extension::admin.settings_markets.delete_confirm', { name: `${title.value} (${props.market.currency})` }),
        message: t('extension::admin.settings_markets.delete_message'),
        confirmLabel: t('extension::admin.settings_markets.delete'),
        tone: 'danger',
    });
    if (answer !== false) router.delete(url, { preserveScroll: true });
}
</script>

<template>
    <AdminPanel as="section" class="p-6" :data-market="market.code">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-base font-semibold text-slate-900">
                {{ title }}
            </h2>
            <StatusBadge v-if="market.is_default" :label="t('extension::admin.settings_markets.default')" tone="info" />
            <StatusBadge
                v-else
                :label="market.is_active ? t('extension::admin.settings_markets.active') : t('extension::admin.settings_markets.inactive')"
                :tone="market.is_active ? 'success' : 'neutral'"
            />
        </div>
        <p v-if="market.is_active && market.is_locale_default" class="mt-1 text-sm text-slate-500" data-locale-default>{{ t('extension::admin.settings_markets.locale_default', { language: market.locale_label }) }}</p>
        <button v-else-if="market.can_prefer" type="button" :class="secondaryButton" class="mt-2" data-market-prefer @click="prefer">{{ t('extension::admin.settings_markets.prefer', { language: market.locale_label }) }}</button>
        <dl v-if="market.is_default" class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-slate-500">{{ t('extension::admin.settings_markets.currency') }}</dt>
                <dd class="font-medium text-slate-900">{{ market.currency }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">{{ t('extension::admin.settings_markets.language') }}</dt>
                <dd class="font-medium text-slate-900">{{ market.locale_label }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">{{ t('extension::admin.settings_markets.countries') }}</dt>
                <dd class="font-medium text-slate-900">{{ market.country_names.join(', ') }}</dd>
            </div>
        </dl>
        <p v-if="!market.locale_supported" class="mt-3 text-sm text-amber-700">{{ t('extension::admin.settings_markets.language_unsupported') }}</p>

        <template v-if="!market.is_default">
            <form v-if="market.needs_rate" class="mt-5 border-t border-slate-200 pt-5" @submit.prevent="addRate">
                <h3 class="text-sm font-semibold text-slate-900">{{ t('extension::admin.settings_markets.rate') }}</h3>
                <p class="mt-1 text-sm text-slate-500">{{ t('extension::admin.settings_markets.rate_hint') }}</p>
                <div class="mt-3 flex flex-wrap items-end gap-3">
                    <FormField :label="t('extension::admin.settings_markets.rate_amount', { currency: market.currency })" :error="rateForm.errors.amount" required>
                        <div class="flex items-center gap-2">
                            <input v-model="rateForm.amount" type="text" inputmode="decimal" autocomplete="off" :class="inputClass" class="w-48 text-right tabular-nums" data-market-rate />
                            <span class="text-sm text-slate-500" aria-hidden="true">{{ storeMoney.symbol }}</span>
                        </div>
                    </FormField>
                    <button type="submit" :class="secondaryButton" :disabled="rateForm.processing || !rateForm.amount">{{ t('extension::admin.settings_markets.add_rate') }}</button>
                </div>
                <ul v-if="market.rates.length" class="mt-3 space-y-1 text-sm text-slate-600">
                    <li v-for="(rate, index) in market.rates" :key="index" class="flex gap-3" :class="index === 0 ? 'font-medium text-slate-900' : ''">
                        <span class="tabular-nums">{{ rate.amount }}</span>
                        <span>{{ t('extension::admin.settings_markets.rate_since', { time: rate.effective_at }) }}</span>
                    </li>
                </ul>
                <p v-else class="mt-3 text-sm text-amber-700">{{ t('extension::admin.settings_markets.no_rate') }}</p>
            </form>

            <form class="mt-5 space-y-4 border-t border-slate-200 pt-5" @submit.prevent="saveMarket">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField :label="t('extension::admin.settings_markets.currency')" :error="form.errors.currency" :hint="market.is_active ? t('extension::admin.settings_markets.currency_locked') : undefined" required>
                        <Combobox v-model="form.currency" :options="currencies" :disabled="market.is_active" />
                    </FormField>
                    <FormField :label="t('extension::admin.settings_markets.language')" :error="form.errors.locale" required>
                        <Select v-model="form.locale" :options="localeOptions" />
                    </FormField>
                </div>
                <FormField data-market-countries :label="t('extension::admin.settings_markets.countries')" :error="form.errors.countries">
                    <MultiSelect v-model="form.countries" :options="countries" :placeholder="t('extension::admin.settings_markets.countries_placeholder')" />
                </FormField>
                <label class="flex items-start gap-2 text-sm text-slate-700">
                    <input v-model="form.is_active" type="checkbox" class="mt-0.5" data-market-active />
                    <span>
                        {{ t('extension::admin.settings_markets.enable') }}
                        <span class="block text-slate-500">{{ t('extension::admin.settings_markets.enable_hint', { currency: market.currency }) }}</span>
                    </span>
                </label>
                <div class="flex justify-between gap-3">
                    <button type="submit" :class="primaryButton" :disabled="form.processing" data-market-save>{{ t('shared::admin.forms.save') }}</button>
                    <button v-if="!market.is_active" type="button" :class="dangerButton" data-market-delete @click="remove">{{ t('extension::admin.settings_markets.delete') }}</button>
                </div>
            </form>
        </template>
    </AdminPanel>
</template>
