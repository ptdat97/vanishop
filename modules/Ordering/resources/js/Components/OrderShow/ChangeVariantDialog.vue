<script setup lang="ts">
import { t } from '@admin/i18n';
import Dialog from '@admin/Components/Dialog.vue';
import FormField from '@admin/Components/FormField.vue';
import Select from '@admin/Components/Select.vue';
import { useAdminForm } from '@admin/forms';
import { inputClass, primaryButton } from '@admin/styles';
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { OrderLine, VariantChoices } from './types';

/** Hộp đổi size/màu của một dòng (L41): lựa chọn tải khi mở (`only: ['variantChoices']`). */
const props = defineProps<{
    /** URL của đơn (`…/orders/{id}`). */
    url: string;
    lockVersion: number;
    variantChoices?: VariantChoices;
}>();

const variantLine = ref<OrderLine | null>(null);
const variantDialogOpen = ref(false);
const loadingVariantChoices = ref(false);

const {
    form: variantForm,
    save: submitVariantChange,
} = useAdminForm({ line_id: 0, variant_id: 0, quantity: 1, reason: '', lock_version: props.lockVersion }, {
    leaveGuard: false,
    lockVersion: () => props.lockVersion,
});

const lineVariantChoices = computed(() =>
    variantLine.value ? (props.variantChoices?.[variantLine.value.id] ?? []) : [],
);

const variantOptions = computed(() =>
    lineVariantChoices.value.map((choice) => ({
        value: choice.variant_id,
        label: `${choice.label || choice.sku} · ${choice.sku} · ${choice.available === null
            ? t('ordering::admin.orders_show.change_variant_in_stock')
            : choice.available > 0
                ? t('ordering::admin.orders_show.change_variant_available', { count: choice.available })
                : t('ordering::admin.orders_show.change_variant_out_of_stock')}`,
        disabled: choice.available !== null && choice.available < variantForm.quantity,
    })),
);

const canSubmitVariantChange = computed(
    () =>
        !variantForm.processing &&
        variantForm.variant_id > 0 &&
        Number.isInteger(variantForm.quantity) &&
        variantForm.quantity >= 1 &&
        variantForm.quantity <= (variantLine.value?.quantity ?? 0) &&
        !!variantForm.reason.trim(),
);

function openVariantChange(line: OrderLine): void {
    variantLine.value = line;
    variantForm.defaults({ line_id: line.id, variant_id: 0, quantity: line.quantity, reason: '', lock_version: props.lockVersion });
    variantForm.reset();
    variantForm.clearErrors();
    variantDialogOpen.value = true;
    loadingVariantChoices.value = true;
    router.reload({
        only: ['variantChoices'],
        onFinish: () => {
            loadingVariantChoices.value = false;
        },
    });
}

function changeVariant(): void {
    if (!canSubmitVariantChange.value) return;

    submitVariantChange('post', `${props.url}/change-variant`, {
        preserveScroll: true,
        onSuccess: () => {
            variantDialogOpen.value = false;
        },
    });
}


defineExpose({ open: openVariantChange });
</script>

<template>
    <Dialog v-model:open="variantDialogOpen" :title="t('ordering::admin.orders_show.change_variant_title')"
        :subtitle="variantLine ? `${variantLine.name} · ${variantLine.variant_label || variantLine.sku}` : undefined"
        :dirty="variantForm.isDirty">
        <form id="change-variant-form" class="space-y-4" data-change-variant-form @submit.prevent="changeVariant">
            <FormField :label="t('ordering::admin.orders_show.change_variant_to')" :error="variantForm.errors.variant_id" for="change-variant-to" required>
                <Select id="change-variant-to" v-model="variantForm.variant_id" :options="variantOptions" :disabled="loadingVariantChoices"
                    :empty-label="t('ordering::admin.orders_show.change_variant_choose')" :empty-value="0" />
            </FormField>
            <p v-if="loadingVariantChoices || !lineVariantChoices.length" class="text-sm text-slate-500" aria-live="polite">
                {{ loadingVariantChoices ? t('ordering::admin.orders_show.change_variant_loading') : t('ordering::admin.orders_show.change_variant_none') }}
            </p>

            <FormField :label="t('ordering::admin.orders_show.change_variant_quantity')" :error="variantForm.errors.quantity" required
                :hint="t('ordering::admin.orders_show.change_variant_quantity_hint', { count: variantLine?.quantity ?? 0 })">
                <input v-model.number="variantForm.quantity" type="number" min="1" step="1" :max="variantLine?.quantity ?? 1"
                    :class="[inputClass, 'w-24']" required data-variant-quantity />
            </FormField>

            <FormField :label="t('ordering::admin.orders_show.change_variant_reason')" :error="variantForm.errors.reason" required>
                <input v-model="variantForm.reason" :class="inputClass" maxlength="255" required
                    :placeholder="t('ordering::admin.orders_show.change_variant_reason_placeholder')" data-variant-reason />
            </FormField>

            <p class="text-xs text-slate-500">{{ t('ordering::admin.orders_show.change_variant_help') }}</p>
        </form>

        <template #footer>
            <button type="submit" form="change-variant-form" :class="primaryButton" :disabled="!canSubmitVariantChange" data-variant-submit>
                {{ t('ordering::admin.orders_show.change_variant_submit') }}
            </button>
        </template>
    </Dialog>
</template>
