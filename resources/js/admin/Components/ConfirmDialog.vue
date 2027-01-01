<script setup lang="ts">
import AdminButton from '@admin/Components/AdminButton.vue';
import { t } from '@admin/i18n';
import Select from '@admin/Components/Select.vue';
import { confirmState, settleConfirm } from '@admin/confirm';
import { inputClass } from '@admin/styles';
import { AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogOverlay, AlertDialogPortal, AlertDialogRoot, AlertDialogTitle } from 'reka-ui';
import { computed, reactive, watch } from 'vue';

/** Hộp xác nhận dùng chung, gắn một lần trong AdminLayout; trang gọi `confirmAction()` hoặc `promptFields()`. */
const values = reactive<Record<string, string>>({});
const options = computed(() => confirmState.options);
const blocked = computed(() => (options.value?.fields ?? []).some((field) => field.required === true && (values[field.key] ?? '').trim() === ''));

watch(
    () => confirmState.open,
    (open) => {
        if (open) {
            for (const key of Object.keys(values)) {
                delete values[key];
            }
            for (const field of options.value?.fields ?? []) {
                values[field.key] = field.value ?? '';
            }
        }
    },
);

function onOpenChange(open: boolean): void {
    if (!open && confirmState.open) {
        settleConfirm(false);
    }
}

function accept(): void {
    if (!blocked.value) {
        settleConfirm(Object.fromEntries(Object.entries(values).map(([key, value]) => [key, value.trim()])));
    }
}
</script>

<template>
    <AlertDialogRoot :open="confirmState.open" @update:open="onOpenChange">
        <AlertDialogPortal>
            <!-- Tầng 60 (styles.ts): luôn trên mọi Dialog (z-50), kể cả popup teleport sau hộp này (trang mount lại khi điều hướng). -->
            <AlertDialogOverlay class="fixed inset-0 z-[60] bg-slate-950/50" />
            <AlertDialogContent v-if="options" class="fixed top-1/2 left-1/2 z-[60] w-[calc(100vw-2rem)] max-w-md -translate-x-1/2 -translate-y-1/2 rounded-lg bg-white p-5 shadow-xl focus:outline-none">
                <form @submit.prevent="accept">
                    <AlertDialogTitle class="font-display text-lg font-semibold text-slate-900">{{ options.title }}</AlertDialogTitle>
                    <AlertDialogDescription v-if="options.message" class="mt-2 text-sm text-slate-600">{{ options.message }}</AlertDialogDescription>
                    <ul v-if="options.details?.length" class="mt-2 max-h-48 list-inside list-disc overflow-y-auto text-xs text-slate-600" data-confirm-details>
                        <li v-for="detail in options.details" :key="detail">{{ detail }}</li>
                    </ul>
                    <label v-for="(field, index) in options.fields" :key="field.key" class="mt-4 block text-sm">
                        <span class="mb-1 block font-medium text-slate-700">{{ field.label }}</span>
                        <Select v-if="field.options" v-model="values[field.key]" :options="field.options" :empty-label="t('shared::admin.confirm_dialog.choose')" :aria-label="field.label" />
                        <input
                            v-else
                            v-model="values[field.key]"
                            :class="inputClass"
                            :maxlength="field.maxlength ?? 255"
                            :placeholder="field.placeholder"
                            :required="field.required"
                            :autofocus="index === 0"
                        />
                    </label>
                    <div class="mt-5 flex justify-end gap-2">
                        <AdminButton as-child>
                            <AlertDialogCancel type="button">{{ t('shared::admin.confirm_dialog.never_mind') }}</AlertDialogCancel>
                        </AdminButton>
                        <AdminButton type="submit" :variant="options.tone === 'danger' ? 'danger' : 'primary'" :disabled="blocked">{{ options.confirmLabel ?? t('shared::admin.confirm_dialog.consented') }}</AdminButton>
                    </div>
                </form>
            </AlertDialogContent>
        </AlertDialogPortal>
    </AlertDialogRoot>
</template>
