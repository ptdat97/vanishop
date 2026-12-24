<script setup lang="ts">
import { useAdminForm } from '@admin/forms';
import { t } from '@admin/i18n';
import type { Option } from '@admin/types';
import AdminPanel from '@admin/Components/AdminPanel.vue';
import Combobox from '@admin/Components/Combobox.vue';
import FormField from '@admin/Components/FormField.vue';
import Select from '@admin/Components/Select.vue';
import { primaryButton } from '@admin/styles';

/** Thêm thị trường nước ngoài: chọn tiền tệ và ngôn ngữ; nước, tỷ giá và bật/tắt nhập ở thẻ của thị trường vừa thêm. */
const props = defineProps<{ currencies: Option[]; locales: Option[]; defaultLocale: string; baseUrl: string }>();

const { form, save } = useAdminForm<{ currency: string; locale: string }>({ currency: '', locale: props.defaultLocale });
const add = (): void => save('post', `${props.baseUrl}/markets`, { preserveScroll: true, onSuccess: () => form.reset() });
</script>

<template>
    <AdminPanel as="section" class="p-6" data-market-create>
        <h2 class="text-base font-semibold text-slate-900">{{ t('extension::admin.settings_markets.add') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ t('extension::admin.settings_markets.add_hint') }}</p>
        <form class="mt-4 space-y-4" @submit.prevent="add">
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField :label="t('extension::admin.settings_markets.currency')" :error="form.errors.currency" required>
                    <Combobox v-model="form.currency" :options="currencies" :placeholder="t('extension::admin.settings_markets.currency_placeholder')" />
                </FormField>
                <FormField :label="t('extension::admin.settings_markets.language')" :error="form.errors.locale" :hint="t('extension::admin.settings_markets.language_hint')" required>
                    <Select v-model="form.locale" :options="locales" />
                </FormField>
            </div>
            <button type="submit" :class="primaryButton" :disabled="form.processing || !form.currency">{{ t('extension::admin.settings_markets.add') }}</button>
        </form>
    </AdminPanel>
</template>
