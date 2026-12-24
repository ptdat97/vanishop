<script setup lang="ts">
import { t } from '@admin/i18n';
import { useAdminForm } from '@admin/forms';
import DateInput from '@admin/Components/DateInput.vue';
import WeeklyScheduleInput, { type WeeklyWindow } from '@admin/Components/WeeklyScheduleInput.vue';
import FormField from '@admin/Components/FormField.vue';
import FormSaveBar from '@admin/Components/FormSaveBar.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Select from '@admin/Components/Select.vue';
import { confirmAction } from '@admin/confirm';
import { recordOptions } from '@admin/options';
import { inputClass } from '@admin/styles';
import { Head, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

/**
 * Tạo/sửa bảng giá — thao tác gọn (đợt 2): tạo chỉ cần Loại (Sale / Thành viên), Tên, khung giờ; mã và độ ưu tiên tự sinh
 * (sửa được trong "Nâng cao"). Bảng giá niêm yết là duy nhất (mã `base`): không tạo thêm, không đổi loại.
 */
const props = defineProps<{
    baseUrl: string;
    labels: { price_list_type: Record<string, string>; price_list_status: Record<string, string> };
    priceList: null | {
        id: number;
        code: string;
        name: string;
        type: string;
        currency: string;
        deletable: boolean;
        customer_group_id: number | null;
        priority: number;
        starts_at: string | null;
        ends_at: string | null;
        recurrence: WeeklyWindow[] | null;
        status: string;
        lock_version: number;
        quota_limit: number | null;
        quota_per_customer: number | null;
        quota_sold: number | null;
    };
    types: string[];
    /** Tiền tệ chọn được khi tạo; một tiền tệ thì không hiện ô chọn. */
    currencies: Array<{ code: string; has_base: boolean }>;
    defaultPriorities: Record<string, number>;
    customerGroups: Array<{ id: number; code: string; name: string }>;
}>();

const isBase = computed(() => props.priceList?.type === 'base');
const typeHelp: Record<string, string> = {
    sale: t('pricing::admin.price_lists_form.time_limited_discounted_prices_end'),
    member: t('pricing::admin.price_lists_form.special_prices_customer_group_vip'),
    base: t('pricing::admin.price_lists_form.store_s_regular_selling_price'),
};

const { form, save } = useAdminForm(
    {
        code: props.priceList?.code ?? '',
        name: props.priceList?.name ?? '',
        type: props.priceList?.type ?? 'sale',
        currency_code: props.priceList?.currency ?? props.currencies[0]?.code ?? '',
        customer_group_id: props.priceList?.customer_group_id ?? (null as number | null),
        priority: props.priceList?.priority ?? (null as number | null),
        starts_at: props.priceList?.starts_at ?? null,
        ends_at: props.priceList?.ends_at ?? null,
        recurrence: (props.priceList?.recurrence ?? null) as WeeklyWindow[] | null,
        status: props.priceList?.status ?? 'active',
        lock_version: props.priceList?.lock_version ?? null,
        quota_limit: props.priceList?.quota_limit ?? (null as number | null),
        quota_per_customer: props.priceList?.quota_per_customer ?? (null as number | null),
    },
    { lockVersion: () => props.priceList?.lock_version },
);
/** Tiền tệ chưa có bảng niêm yết thì được tạo; mỗi tiền tệ chỉ một bảng. */
const availableTypes = computed(() => (props.priceList || props.currencies.find((option) => option.code === form.currency_code)?.has_base !== false ? props.types : ['base', ...props.types]));
watch(availableTypes, (types) => {
    if (!types.includes(form.type)) form.type = types[0];
});
const advanced = ref(Boolean(props.priceList && (form.errors.code || form.errors.priority)));

function submit(): void {
    if (props.priceList) {
        save('put', `${props.baseUrl}/${props.priceList.id}`);
    } else {
        save('post', props.baseUrl);
    }
}

async function destroy(): Promise<void> {
    if (props.priceList && (await confirmAction({ title: t('pricing::admin.price_lists_form.delete_price_list'), message: t('pricing::admin.price_lists_form.all_prices_list_deleted_too'), confirmLabel: t('pricing::admin.price_lists_form.delete'), tone: 'danger' })) !== false) {
        router.delete(`${props.baseUrl}/${props.priceList.id}`);
    }
}
</script>

<template>
    <Head :title="priceList ? t('pricing::admin.price_lists_form.price_list_details') : t('pricing::admin.price_lists_form.add_price_list')" />
    <PageHeader :back-url="priceList ? `${baseUrl}/${priceList.id}/prices` : baseUrl" :title="priceList ? t('pricing::admin.price_lists_form.price_list_details_name', { name: priceList.name }) : t('pricing::admin.price_lists_form.add_price_list')">
    </PageHeader>

    <form id="price-list-form" class="grid max-w-3xl gap-4 rounded-lg border border-slate-200 bg-white p-5 sm:grid-cols-2" @submit.prevent="submit">
        <FormField v-if="!priceList && currencies.length > 1" for="price-list-currency" :label="t('pricing::admin.price_lists_form.currency')" class="sm:col-span-2" :hint="t('pricing::admin.price_lists_form.currency_hint')" :error="form.errors.currency_code">
            <Select v-model="form.currency_code" :options="currencies.map((option) => ({ value: option.code, label: option.code }))" id="price-list-currency" />
        </FormField>
        <FormField :label="t('pricing::admin.price_lists_form.type')" class="sm:col-span-2" :error="form.errors.type">
            <div v-if="isBase" class="text-sm text-slate-600">{{ labels.price_list_type.base }} — {{ typeHelp.base }}</div>
            <div v-else class="grid gap-2 sm:grid-cols-2" role="radiogroup" :aria-label="t('pricing::admin.price_lists_form.price_list_type')">
                <label v-for="type in availableTypes" :key="type" class="flex cursor-pointer gap-2 rounded-md border p-3 text-sm" :class="form.type === type ? 'border-indigo-500 bg-indigo-50' : 'border-slate-200'">
                    <input v-model="form.type" type="radio" :value="type" class="mt-0.5" />
                    <span><span class="font-medium">{{ type === 'base' ? labels.price_list_type.base : type === 'sale' ? 'Sale' : t('pricing::admin.price_lists_form.member') }}</span><span class="block text-xs text-slate-500">{{ typeHelp[type] }}</span></span>
                </label>
            </div>
        </FormField>
        <FormField v-if="form.type === 'member'" :label="t('pricing::admin.price_lists_form.customer_groups')" class="sm:col-span-2" :hint="t('pricing::admin.price_lists_form.customers_group_see_these_prices')" :error="form.errors.customer_group_id">
            <Select v-model="form.customer_group_id" :options="recordOptions(customerGroups, (group) => group.name)" :empty-label="t('pricing::admin.price_lists_form.choose_customer_group')" :empty-value="null" />
        </FormField>
        <FormField :label="t('pricing::admin.price_lists_form.name')" class="sm:col-span-2" :error="form.errors.name" required><input v-model="form.name" :class="inputClass" :placeholder="t('pricing::admin.price_lists_form.end_season_sale_12_2026')" :aria-label="t('pricing::admin.price_lists_form.price_list_name')" /></FormField>
        <FormField :label="t('pricing::admin.price_lists_form.started')" :hint="t('pricing::admin.price_lists_form.leave_empty_starts_now')" :error="form.errors.starts_at"><DateInput v-model="form.starts_at" with-time /></FormField>
        <FormField :label="t('pricing::admin.price_lists_form.ends')" :hint="t('pricing::admin.price_lists_form.leave_empty_never_expires')" :error="form.errors.ends_at"><DateInput v-model="form.ends_at" with-time /></FormField>
        <div v-if="form.type !== 'base'" class="sm:col-span-2"><WeeklyScheduleInput v-model="form.recurrence" :error="form.errors.recurrence" /></div>
        <FormField v-if="priceList" :label="t('pricing::admin.price_lists_form.use')" :error="form.errors.status">
            <label class="flex items-center gap-2 text-sm"><input v-model="form.status" type="checkbox" true-value="active" false-value="inactive" /> {{ form.status === 'active' ? t('pricing::admin.price_lists_form.enable') : t('pricing::admin.price_lists_form.off_customers_do_not_see') }}</label>
        </FormField>

        <fieldset v-if="form.type !== 'base'" class="grid gap-4 border-t border-slate-100 pt-4 sm:col-span-2 sm:grid-cols-2" data-price-list-quota>
            <legend class="sr-only">{{ t('pricing::admin.price_lists_form.quota') }}</legend>
            <div class="sm:col-span-2">
                <h2 class="text-sm font-semibold">{{ t('pricing::admin.price_lists_form.quota') }}</h2>
                <p class="text-xs text-slate-500">{{ t('pricing::admin.price_lists_form.quota_hint') }}</p>
            </div>
            <FormField for="price-list-quota-limit" :label="t('pricing::admin.price_lists_form.quota_limit')" :hint="t('pricing::admin.price_lists_form.quota_limit_hint')" :error="form.errors.quota_limit">
                <input id="price-list-quota-limit" v-model.number="form.quota_limit" :class="inputClass" type="number" min="1" />
                <p v-if="priceList?.quota_limit" class="mt-1 text-xs text-slate-600" data-quota-sold>{{ t('pricing::admin.price_lists_form.quota_sold', { sold: priceList.quota_sold ?? 0, limit: priceList.quota_limit }) }}</p>
            </FormField>
            <FormField for="price-list-quota-per-customer" :label="t('pricing::admin.price_lists_form.quota_per_customer')" :hint="t('pricing::admin.price_lists_form.quota_per_customer_hint')" :error="form.errors.quota_per_customer">
                <input id="price-list-quota-per-customer" v-model.number="form.quota_per_customer" :class="inputClass" type="number" min="1" />
            </FormField>
        </fieldset>

        <details class="sm:col-span-2 text-sm" :open="advanced">
            <summary class="cursor-pointer text-slate-500">{{ t('pricing::admin.price_lists_form.advanced_code_priority') }}</summary>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <FormField :label="t('pricing::admin.price_lists_form.code')" :hint="priceList ? t('pricing::admin.price_lists_form.lowercase_letters_digits') : t('pricing::admin.price_lists_form.leave_empty_generated_from_name')" :error="form.errors.code">
                    <input v-model="form.code" :class="inputClass" :disabled="isBase" />
                </FormField>
                <FormField :label="t('pricing::admin.price_lists_form.priority')" :hint="t('pricing::admin.price_lists_form.priority_breaks_ties', { type: defaultPriorities[form.type] ?? 10 })" :error="form.errors.priority">
                    <input v-model.number="form.priority" :class="inputClass" type="number" />
                </FormField>
            </div>
        </details>

    </form>
    <FormSaveBar form="price-list-form" :processing="form.processing" :dirty="form.isDirty" :save-label="priceList ? undefined : t('pricing::admin.price_lists_form.create_price_list')" :deletable="priceList?.deletable ?? false" @delete="destroy" />
</template>
