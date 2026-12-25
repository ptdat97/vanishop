<script setup lang="ts">
import { t } from '@admin/i18n';
import { useCountdown } from '@admin/countdown';
import FormField from '@admin/Components/FormField.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Select from '@admin/Components/Select.vue';
import { dangerButton, inputClass, primaryButton, secondaryButton } from '@admin/styles';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

/** Hồ sơ của tôi (§3.3-3): tên, ngôn ngữ Admin riêng (thông báo, lỗi, nhãn từ server), số điện thoại (xác minh bằng mã), đổi mật khẩu. */
const props = defineProps<{
    profile: { name: string; email: string; locale: string | null };
    locales: Array<{ code: string; label: string }>;
    defaultLocale: string;
    phone: { number: string | null; can_verify: boolean; login_allowed: boolean; pending: null | { phone: string; resend_in: number } };
}>();

const profile = useForm({ name: props.profile.name, locale: props.profile.locale });
const password = useForm({ current_password: '', password: '', password_confirmation: '' });
const localeOptions = props.locales.map((locale) => ({ value: locale.code, label: locale.label }));
const defaultLabel = props.locales.find((locale) => locale.code === props.defaultLocale)?.label ?? props.defaultLocale;

function saveProfile(): void {
    profile.put(window.location.pathname, { preserveScroll: true });
}

function savePassword(): void {
    password.put(`${window.location.pathname}/mat-khau`, { preserveScroll: true, onSuccess: () => password.reset() });
}

// Số điện thoại: số mới chỉ được lưu khi nhập đúng mã; `editing` = quay lại nhập số trong lúc đang chờ mã.
const phone = useForm({ phone: '', current_password: '' });
const code = useForm({ code: '' });
const editing = ref(false);
const enteringCode = computed(() => props.phone.pending !== null && !editing.value);
const resendIn = useCountdown(() => (props.phone.pending ? { seconds: props.phone.pending.resend_in } : null));
const phoneUrl = `${window.location.pathname}/so-dien-thoai`;

function sendPhoneCode(): void {
    phone.post(`${phoneUrl}/gui-ma`, {
        preserveScroll: true,
        onSuccess: () => {
            phone.reset();
            code.reset();
            editing.value = false;
        },
    });
}

function confirmPhone(): void {
    code.put(phoneUrl, { preserveScroll: true, onSuccess: () => code.reset() });
}

function removePhone(): void {
    phone.delete(phoneUrl, { preserveScroll: true, onSuccess: () => phone.reset() });
}
</script>

<template>
    <Head :title="t('identity::admin.profile.my_profile')" />
    <PageHeader :title="t('identity::admin.profile.my_profile')" :subtitle="props.profile.email" />

    <div class="grid gap-6 lg:grid-cols-2">
        <form class="space-y-3 rounded-lg border border-slate-200 bg-white p-5" @submit.prevent="saveProfile">
            <h2 class="text-sm font-medium">{{ t('identity::admin.profile.information') }}</h2>
            <FormField :label="t('identity::admin.profile.display_name')" for="profile-name" :error="profile.errors.name" required><input id="profile-name" v-model="profile.name" :class="inputClass" /></FormField>
            <FormField :label="t('identity::admin.profile.admin_language')" :hint="t('identity::admin.profile.language_notifications_errors_status_labels')" :error="profile.errors.locale">
                <Select v-model="profile.locale" :options="localeOptions" :empty-label="t('identity::admin.profile.store_default_default_label', { default_label: defaultLabel })" :empty-value="null" />
            </FormField>
            <button type="submit" :class="primaryButton" :disabled="profile.processing">{{ t('identity::admin.profile.save') }}</button>
        </form>

        <form class="space-y-3 rounded-lg border border-slate-200 bg-white p-5" @submit.prevent="savePassword">
            <h2 class="text-sm font-medium">{{ t('identity::admin.profile.change_password') }}</h2>
            <FormField :label="t('identity::admin.profile.current_password')" for="current-password" :error="password.errors.current_password" required>
                <input id="current-password" v-model="password.current_password" :class="inputClass" type="password" autocomplete="current-password" />
            </FormField>
            <FormField :label="t('identity::admin.profile.new_password')" for="new-password" :error="password.errors.password" required>
                <input id="new-password" v-model="password.password" :class="inputClass" type="password" autocomplete="new-password" />
            </FormField>
            <FormField :label="t('identity::admin.profile.confirm_new_password')" for="new-password-confirmation">
                <input id="new-password-confirmation" v-model="password.password_confirmation" :class="inputClass" type="password" autocomplete="new-password" />
            </FormField>
            <button type="submit" :class="primaryButton" :disabled="password.processing">{{ t('identity::admin.profile.change_password') }}</button>
        </form>

        <section v-if="props.phone.can_verify || props.phone.number" class="space-y-3 rounded-lg border border-slate-200 bg-white p-5" data-profile-phone>
            <h2 class="text-sm font-medium">{{ t('identity::admin.profile.phone') }}</h2>
            <p class="text-sm text-slate-600">{{ props.phone.number ? t('identity::admin.profile.phone_current', { phone: props.phone.number }) : t('identity::admin.profile.phone_none') }}</p>
            <p v-if="props.phone.login_allowed" class="text-xs text-slate-500">{{ t('identity::admin.profile.phone_login_allowed') }}</p>

            <form v-if="enteringCode" class="space-y-3" @submit.prevent="confirmPhone">
                <FormField :label="t('identity::admin.profile.phone_code')" :hint="t('identity::admin.profile.phone_code_hint', { phone: props.phone.pending?.phone ?? '' })" for="phone-code" :error="code.errors.code || (code.errors as Record<string, string>).phone" required>
                    <input id="phone-code" v-model="code.code" :class="inputClass" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10" />
                </FormField>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" :class="primaryButton" :disabled="code.processing">{{ t('identity::admin.profile.phone_confirm') }}</button>
                    <button type="button" :class="secondaryButton" :disabled="resendIn > 0" @click="editing = true">
                        {{ resendIn > 0 ? t('identity::admin.profile.phone_retry_in', { seconds: resendIn }) : t('identity::admin.profile.phone_retry') }}
                    </button>
                </div>
            </form>
            <form v-else class="space-y-3" @submit.prevent="sendPhoneCode">
                <FormField v-if="props.phone.can_verify" :label="t('identity::admin.profile.phone_new')" for="profile-phone" :error="phone.errors.phone" required>
                    <input id="profile-phone" v-model="phone.phone" :class="inputClass" type="tel" inputmode="tel" autocomplete="tel" />
                </FormField>
                <FormField :label="t('identity::admin.profile.current_password')" for="phone-current-password" :error="phone.errors.current_password" required>
                    <input id="phone-current-password" v-model="phone.current_password" :class="inputClass" type="password" autocomplete="current-password" />
                </FormField>
                <div class="flex flex-wrap gap-2">
                    <button v-if="props.phone.can_verify" type="submit" :class="primaryButton" :disabled="phone.processing">{{ t('identity::admin.profile.phone_send_code') }}</button>
                    <button v-if="props.phone.number" type="button" :class="dangerButton" :disabled="phone.processing" @click="removePhone">{{ t('identity::admin.profile.phone_remove') }}</button>
                </div>
            </form>
        </section>
    </div>
</template>
