<script setup lang="ts">
import { useAdminForm } from '@admin/forms';
import { t } from '@admin/i18n';
import AdminPanel from '@admin/Components/AdminPanel.vue';
import FormField from '@admin/Components/FormField.vue';
import MoneyInput from '@admin/Components/MoneyInput.vue';
import MultiSelect from '@admin/Components/MultiSelect.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { primaryButton, secondaryButton } from '@admin/styles';

export interface Market {
    code: string;
    currency: string;
    locale: string;
    locale_supported: boolean;
    countries: string[];
    country_names: string[];
    is_default: boolean;
    is_active: boolean;
    needs_rate: boolean;
    rates: { amount: string; effective_at: string }[];
}

/** Một thị trường: thị trường mặc định chỉ xem; thị trường khác chọn nước, bật/tắt và nhập tỷ giá. */
const props = defineProps<{ market: Market; countries: { value: string; label: string }[]; baseUrl: string }>();

const url = `${props.baseUrl}/markets/${props.market.code}`;
const { form, save } = useAdminForm<{ countries: string[]; is_active: boolean }>({ countries: [...props.market.countries], is_active: props.market.is_active });
const { form: rateForm, save: saveRate } = useAdminForm<{ amount: number | null }>({ amount: null });

const addRate = (): void => saveRate('post', `${url}/rates`, { preserveScroll: true, preserveState: true, onSuccess: () => rateForm.reset() });
</script>

<template>
    <AdminPanel as="section" class="p-6" :data-market="market.code">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-base font-semibold text-slate-900">
                {{ market.is_default ? t('extension::admin.settings_markets.home_market') : t('extension::admin.settings_markets.other_market') }}
            </h2>
            <StatusBadge v-if="market.is_default" :label="t('extension::admin.settings_markets.default')" tone="info" />
            <StatusBadge
                v-else
                :label="market.is_active ? t('extension::admin.settings_markets.active') : t('extension::admin.settings_markets.inactive')"
                :tone="market.is_active ? 'success' : 'neutral'"
            />
        </div>
        <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-slate-500">{{ t('extension::admin.settings_markets.currency') }}</dt>
                <dd class="font-medium text-slate-900">{{ market.currency }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">{{ t('extension::admin.settings_markets.language') }}</dt>
                <dd class="font-medium text-slate-900">{{ market.locale }}</dd>
            </div>
            <div v-if="market.is_default">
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
                        <MoneyInput v-model="rateForm.amount" class="w-48" data-market-rate />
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

            <form class="mt-5 space-y-4 border-t border-slate-200 pt-5" @submit.prevent="save('put', url)">
                <FormField :label="t('extension::admin.settings_markets.countries')" :error="form.errors.countries">
                    <MultiSelect v-model="form.countries" :options="countries" :placeholder="t('extension::admin.settings_markets.countries_placeholder')" />
                </FormField>
                <label class="flex items-start gap-2 text-sm text-slate-700">
                    <input v-model="form.is_active" type="checkbox" class="mt-0.5" data-market-active />
                    <span>
                        {{ t('extension::admin.settings_markets.enable') }}
                        <span class="block text-slate-500">{{ t('extension::admin.settings_markets.enable_hint', { currency: market.currency }) }}</span>
                    </span>
                </label>
                <button type="submit" :class="primaryButton" :disabled="form.processing">{{ t('shared::admin.forms.save') }}</button>
            </form>
        </template>
    </AdminPanel>
</template>
