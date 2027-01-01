<script setup lang="ts">
import { useCountdown } from '@admin/countdown';
import { t } from '@admin/i18n';
import GuestLayout from '@admin/Layouts/GuestLayout.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

defineOptions({ layout: GuestLayout });

/** `phoneLogin`: null khi không vai trò nào được bật hoặc chưa có kênh gửi mã; `pending`: mã đang chờ nhập (ADR-020). */
const props = defineProps<{
    action: string;
    forgotUrl: string;
    phoneLogin: null | { codeUrl: string; verifyUrl: string; cancelUrl: string; pending: null | { phone: string; resend_in: number } };
}>();
const page = usePage();
const notice = computed(() => (page.flash.toasts as Array<{ type: string; message: string }> | undefined)?.find((item) => item.type === 'success')?.message ?? null);

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

function submit(): void {
    form.post(props.action, { onFinish: () => form.reset('password') });
}

const pending = computed(() => props.phoneLogin?.pending ?? null);
const method = ref<'password' | 'phone'>(pending.value ? 'phone' : 'password');
const phoneForm = useForm({ phone: '' });
const codeForm = useForm({ code: '' });
const resendIn = useCountdown(() => (pending.value ? { seconds: pending.value.resend_in } : null));

function sendCode(): void {
    if (pending.value) {
        phoneForm.phone = pending.value.phone;
    }
    codeForm.clearErrors();
    phoneForm.post(props.phoneLogin!.codeUrl);
}

function verify(): void {
    phoneForm.clearErrors();
    codeForm.post(props.phoneLogin!.verifyUrl, { onError: () => codeForm.reset('code') });
}

function use(next: 'password' | 'phone'): void {
    method.value = next;
    form.clearErrors();
    phoneForm.reset();
    phoneForm.clearErrors();
    codeForm.reset();
    codeForm.clearErrors();
    if (pending.value) {
        router.delete(props.phoneLogin!.cancelUrl);
    }
}

const inputClass = 'w-full rounded-md border border-slate-300 px-3 py-2 text-sm';
const submitClass = 'w-full rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50';
const linkClass = 'block w-full text-center text-sm text-indigo-600 hover:underline disabled:text-slate-500 disabled:no-underline';
</script>

<template>
    <Head :title="t('identity::admin.auth_login.sign')" />
    <div class="flex min-h-screen items-center justify-center px-4">
        <div class="w-full max-w-sm space-y-4 rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
            <h1 class="text-lg font-semibold">{{ t('identity::admin.auth_login.admin_sign') }}</h1>
            <p v-if="notice" class="rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ notice }}</p>

            <form v-if="!phoneLogin || method === 'password'" class="space-y-4" @submit.prevent="submit">
                <div>
                    <label for="email" class="mb-1 block text-sm font-medium">Email</label>
                    <input id="email" v-model="form.email" type="email" autocomplete="username" required :class="inputClass" />
                    <p v-if="form.errors.email" class="mt-1 text-sm text-red-600" role="alert">{{ form.errors.email }}</p>
                </div>
                <div>
                    <label for="password" class="mb-1 block text-sm font-medium">{{ t('identity::admin.auth_login.password') }}</label>
                    <input id="password" v-model="form.password" type="password" autocomplete="current-password" required :class="inputClass" />
                    <p v-if="form.errors.password" class="mt-1 text-sm text-red-600" role="alert">{{ form.errors.password }}</p>
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="form.remember" type="checkbox" />
                    {{ t('identity::admin.auth_login.remember_me') }}
                </label>
                <button type="submit" :disabled="form.processing" :class="submitClass">{{ t('identity::admin.auth_login.sign') }}</button>
                <Link :href="forgotUrl" :class="linkClass">{{ t('identity::admin.auth_login.forgot_password') }}</Link>
            </form>

            <form v-else-if="!pending" class="space-y-4" data-staff-phone-form @submit.prevent="sendCode">
                <div>
                    <label for="phone" class="mb-1 block text-sm font-medium">{{ t('identity::admin.auth_login.phone') }}</label>
                    <input id="phone" v-model="phoneForm.phone" type="tel" inputmode="tel" autocomplete="tel" required :class="inputClass" />
                    <p v-if="phoneForm.errors.phone" class="mt-1 text-sm text-red-600" role="alert">{{ phoneForm.errors.phone }}</p>
                </div>
                <button type="submit" :disabled="phoneForm.processing" :class="submitClass">{{ t('identity::admin.auth_login.send_code') }}</button>
            </form>

            <form v-else class="space-y-4" data-staff-code-form @submit.prevent="verify">
                <p class="text-sm text-slate-600" role="status">{{ t('identity::admin.auth_login.code_sent', { phone: pending.phone }) }}</p>
                <div>
                    <label for="code" class="mb-1 block text-sm font-medium">{{ t('identity::admin.auth_login.code') }}</label>
                    <input id="code" v-model="codeForm.code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required :class="inputClass" />
                    <p v-if="codeForm.errors.code || phoneForm.errors.phone" class="mt-1 text-sm text-red-600" role="alert">{{ codeForm.errors.code || phoneForm.errors.phone }}</p>
                </div>
                <button type="submit" :disabled="codeForm.processing" :class="submitClass">{{ t('identity::admin.auth_login.sign') }}</button>
                <button type="button" :disabled="resendIn > 0 || phoneForm.processing" :class="linkClass" data-staff-resend @click="sendCode">
                    {{ resendIn > 0 ? t('identity::admin.auth_login.resend_in', { seconds: resendIn }) : t('identity::admin.auth_login.resend') }}
                </button>
                <button type="button" :class="linkClass" @click="use('phone')">{{ t('identity::admin.auth_login.change_phone') }}</button>
            </form>

            <button v-if="phoneLogin" type="button" :class="[linkClass, 'border-t border-slate-200 pt-4']" data-staff-login-method @click="use(method === 'password' ? 'phone' : 'password')">
                {{ method === 'password' ? t('identity::admin.auth_login.use_phone') : t('identity::admin.auth_login.use_password') }}
            </button>
        </div>
    </div>
</template>
