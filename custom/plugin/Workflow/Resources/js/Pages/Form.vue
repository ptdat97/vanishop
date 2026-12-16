<script setup lang="ts">
import AdminPanel from '@admin/Components/AdminPanel.vue';
import FormField from '@admin/Components/FormField.vue';
import MultiSelect from '@admin/Components/MultiSelect.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Select from '@admin/Components/Select.vue';
import SortHandle from '@admin/Components/SortHandle.vue';
import Sortable from '@admin/Components/Sortable.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { confirmAction } from '@admin/confirm';
import { useAdminForm } from '@admin/forms';
import { getJson, HttpError, postJson } from '@admin/http';
import { t } from '@admin/i18n';
import { dangerButton, inputClass, primaryButton, secondaryButton } from '@admin/styles';
import type { SharedProps } from '@admin/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Option<T = string | number> = { value: T; label: string };
/** Giá trị điều kiện/cấu hình bước: kiểu dữ liệu form của Inertia không nhận `unknown`. */
type FieldValue = string | number | boolean | null | Array<string | number>;
type Condition = { type: string; value: FieldValue };
type Step = { id?: string; type: string; config: Record<string, FieldValue>; notification_type?: string | null };
type TriggerOption = Option<string> & { conditions: string[]; steps: string[]; lookup: string };
type DryRun = {
    found: boolean;
    passed: boolean;
    subject: { order_number: string | null; customer_id: number | null };
    conditions: Array<{ type: string; label: string; passed: boolean; actual: string | null }>;
    steps: Array<{ type: string; label: string; will_run: boolean; note: string | null }>;
};

/** Form luật một trang: Khi → Nếu → Thì, giới hạn số lần, thử luật (spec vani.workflow §7.2). */
const props = defineProps<{
    rule: null | { id: number; name: string; trigger: string; conditions: Condition[]; actions: Step[]; run_limit: string; active: boolean; lock_version: number; warnings: string[]; open_runs: number };
    catalog: {
        triggers: TriggerOption[];
        conditions: Array<Option<string> & { input: string }>;
        steps: Option<string>[];
        run_limits: Option<string>[];
        groups: Option<number>[];
        promotions: Option<number>[];
        shipment_statuses: Option<string>[];
        payment_methods: Option<string>[];
        sources: Option<string>[];
        categories: Option<string>[];
        brands: Option<string>[];
        variables: string[];
        max_steps: number;
        wait: { min: number; max: number };
    };
    urls: { index: string; save: string; delete: string | null; dry_run: string; lookup: string; templates: string; runs: string | null };
    can: { manage: boolean };
}>();

const symbol = usePage<SharedProps>().props.app.money.symbol;
const { form, save } = useAdminForm({
    name: props.rule?.name ?? '',
    trigger: props.rule?.trigger ?? 'order_placed',
    conditions: (props.rule?.conditions ?? []).map((condition) => ({ ...condition })) as Condition[],
    actions: (props.rule?.actions ?? []).map((step) => ({ ...step, config: { ...step.config } })) as Step[],
    run_limit: props.rule?.run_limit ?? 'per_subject',
    active: props.rule?.active ?? false,
    lock_version: props.rule?.lock_version ?? (null as number | null),
}, { lockVersion: () => props.rule?.lock_version });
const errors = computed(() => form.errors as Record<string, string | undefined>);

const trigger = computed(() => props.catalog.triggers.find((option) => option.value === form.trigger) ?? props.catalog.triggers[0]);
const conditionInfo = (type: string) => props.catalog.conditions.find((option) => option.value === type);
const conditionChoices = computed(() => props.catalog.conditions.filter((option) => trigger.value.conditions.includes(option.value) && !form.conditions.some((condition) => condition.type === option.value)));
const stepChoices = computed(() => props.catalog.steps.filter((option) => trigger.value.steps.includes(option.value)));
const stepLabel = (type: string) => props.catalog.steps.find((option) => option.value === type)?.label ?? type;
const listOptions: Record<string, Option<string>[]> = {
    payment_method_in: props.catalog.payment_methods,
    order_source_in: props.catalog.sources,
    shipment_status_in: props.catalog.shipment_statuses,
};

/** Đổi sự kiện: bỏ điều kiện/bước sự kiện mới không cung cấp được. */
function changeTrigger(value: string): void {
    form.trigger = value;
    form.conditions = form.conditions.filter((condition) => trigger.value.conditions.includes(condition.type));
    form.actions = form.actions.filter((step) => trigger.value.steps.includes(step.type));
}

const newCondition = ref('');
function addCondition(type: string): void {
    const input = conditionInfo(type)?.input;
    form.conditions.push({ type, value: input === 'list' || input === 'categories' || input === 'brands' ? [] : null });
    newCondition.value = '';
}

const newStep = ref('');
function addStep(type: string): void {
    const defaults: Record<string, Record<string, FieldValue>> = {
        notify: { category: 'transactional' },
        issue_voucher: { promotion_id: null, prefix: '', valid_days: 30 },
        tag: { tag: '' },
        untag: { tag: '' },
        assign_group: { group_id: null },
        customer_note: { note: '' },
        order_note: { note: '' },
        wait: { hours: 24 },
    };
    form.actions.push({ type, config: { ...(defaults[type] ?? {}) } });
    newStep.value = '';
}

/** Lý do huỷ: nhập nhiều cụm, cách nhau bởi dấu phẩy. */
function textList(value: unknown): string {
    return Array.isArray(value) ? value.join(', ') : '';
}
function setTextList(condition: Condition, text: string): void {
    condition.value = text.split(',').map((item) => item.trim()).filter((item) => item !== '');
}

/** Gợi ý tag (datalist): tag đang dùng, nhiều khách trước; vẫn gõ được tag mới. */
const tagSuggestions = ref<Option<string>[]>([]);
let tagTimer: ReturnType<typeof setTimeout> | undefined;
let tagRequest = 0;
function suggestTags(term: string): void {
    clearTimeout(tagTimer);
    tagTimer = setTimeout(async () => {
        const request = ++tagRequest;
        try {
            const found = await lookup('tag')(term);
            if (request === tagRequest) tagSuggestions.value = found;
        } catch {
            /* chỉ là gợi ý — lỗi mạng thì vẫn gõ tay được */
        }
    }, 250);
}

const lookup = (kind: 'category' | 'brand' | 'tag') => async (term: string): Promise<Option<string>[]> =>
    (await getJson<{ data: Option<string>[] }>(props.urls.lookup.replace('__kind__', kind), { q: term })).data;

function submit(): void {
    if (props.rule) save('put', props.urls.save);
    else save('post', props.urls.save);
}

async function destroy(): Promise<void> {
    if (!props.urls.delete) return;
    const ok = await confirmAction({ title: t('vani-workflow::admin.form.confirm_delete'), tone: 'danger', confirmLabel: t('vani-workflow::admin.form.delete') });
    if (ok !== false) router.delete(props.urls.delete);
}

const dryLookup = ref('');
/** Giá trị event mà đơn có thật không mang: trạng thái mới của vận đơn, lý do huỷ. */
const dryEvent = ref<{ shipment_to: string; reason: string }>({ shipment_to: 'returned', reason: '' });
const dryResult = ref<DryRun | null>(null);
const dryError = ref<string | null>(null);
const dryRunning = ref(false);
async function dryRun(): Promise<void> {
    dryRunning.value = true;
    dryError.value = null;
    try {
        const { data } = await postJson<{ data: DryRun }>(props.urls.dry_run, { ...form.data(), lookup: dryLookup.value, event: dryEvent.value });
        dryResult.value = data;
    } catch (error) {
        dryResult.value = null;
        dryError.value = error instanceof HttpError ? error.message : String(error);
    } finally {
        dryRunning.value = false;
    }
}
</script>

<template>
    <div>
        <Head :title="rule ? rule.name : t('vani-workflow::admin.form.title_new')" />
        <PageHeader :title="rule ? rule.name : t('vani-workflow::admin.form.title_new')" :subtitle="t('vani-workflow::admin.form.subtitle')">
            <Link :href="urls.index" :class="secondaryButton">{{ t('vani-workflow::admin.form.back') }}</Link>
            <Link v-if="urls.runs" :href="urls.runs" :class="secondaryButton">{{ t('vani-workflow::admin.form.runs') }}</Link>
        </PageHeader>

        <div v-if="rule?.warnings.length" class="mb-4 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800" data-workflow-warning>
            <p v-for="warning in rule.warnings" :key="warning">⚠ {{ warning }}</p>
        </div>

        <p v-if="rule?.open_runs" class="mb-4 rounded-md border border-sky-200 bg-sky-50 p-3 text-sm text-sky-800" data-workflow-open-runs>
            {{ t('vani-workflow::admin.form.open_runs_notice', { count: rule.open_runs }) }}
        </p>

        <form class="grid gap-4 lg:grid-cols-3" @submit.prevent="submit">
            <div class="space-y-4 lg:col-span-2">
                <AdminPanel class="space-y-4">
                    <FormField :label="t('vani-workflow::admin.form.name')" for="wf-name" :error="errors.name">
                        <input id="wf-name" v-model="form.name" :class="inputClass" maxlength="120" :disabled="!can.manage" />
                    </FormField>
                    <FormField :label="t('vani-workflow::admin.form.when')" for="wf-trigger" :error="errors.trigger">
                        <Select id="wf-trigger" :model-value="form.trigger" :options="catalog.triggers" :disabled="!can.manage" @update:model-value="changeTrigger" />
                    </FormField>
                </AdminPanel>

                <AdminPanel class="space-y-3" data-workflow-conditions>
                    <h2 class="text-sm font-semibold text-slate-800">{{ t('vani-workflow::admin.form.if') }}</h2>
                    <p v-if="!form.conditions.length" class="text-sm text-slate-500">{{ t('vani-workflow::admin.form.no_conditions') }}</p>
                    <div v-for="(condition, index) in form.conditions" :key="condition.type" class="rounded-md border border-slate-200 p-3">
                        <div class="mb-2 flex items-center justify-between gap-2">
                            <span class="text-sm font-medium">{{ index > 0 ? t('vani-workflow::admin.form.and') + ' ' : '' }}{{ conditionInfo(condition.type)?.label }}</span>
                            <button v-if="can.manage" type="button" class="text-xs text-red-600 hover:underline" @click="form.conditions.splice(index, 1)">{{ t('vani-workflow::admin.form.remove') }}</button>
                        </div>
                        <template v-if="conditionInfo(condition.type)?.input === 'money'">
                            <div class="flex items-center gap-2"><input v-model.number="condition.value" type="number" min="0" step="1000" :class="inputClass" /><span class="text-sm text-slate-500">{{ symbol }}</span></div>
                        </template>
                        <input v-else-if="conditionInfo(condition.type)?.input === 'number'" v-model.number="condition.value" type="number" min="1" :class="inputClass" />
                        <MultiSelect v-else-if="listOptions[condition.type]" v-model="condition.value as string[]" :options="listOptions[condition.type]" />
                        <input v-else-if="condition.type === 'cancel_reason_in'" :value="textList(condition.value)" :class="inputClass" :placeholder="t('vani-workflow::admin.form.reason_placeholder')" @change="setTextList(condition, ($event.target as HTMLInputElement).value)" />
                        <MultiSelect v-else-if="conditionInfo(condition.type)?.input === 'categories'" v-model="condition.value as string[]" :search="lookup('category')" :selected-options="catalog.categories" />
                        <MultiSelect v-else-if="conditionInfo(condition.type)?.input === 'brands'" v-model="condition.value as string[]" :search="lookup('brand')" :selected-options="catalog.brands" />
                        <Select v-else-if="conditionInfo(condition.type)?.input === 'group'" v-model="condition.value as number" :options="catalog.groups" :empty-label="t('vani-workflow::admin.form.choose')" :empty-value="null as never" />
                        <input v-else-if="conditionInfo(condition.type)?.input === 'tag'" v-model="condition.value as string" :class="inputClass" maxlength="40" list="vani-workflow-tags" :aria-label="t('vani-workflow::admin.form.tag')" @focus="suggestTags(condition.value as string)" @input="suggestTags(condition.value as string)" />
                        <p v-if="errors[`conditions.${index}.value`] || errors[`conditions.${index}.type`]" class="mt-1 text-sm text-red-600">{{ errors[`conditions.${index}.value`] ?? errors[`conditions.${index}.type`] }}</p>
                    </div>
                    <Select v-if="can.manage && conditionChoices.length" v-model="newCondition" :options="conditionChoices" :placeholder="t('vani-workflow::admin.form.add_condition')" :aria-label="t('vani-workflow::admin.form.add_condition')" @change="addCondition" />
                </AdminPanel>

                <AdminPanel class="space-y-3" data-workflow-steps>
                    <h2 class="text-sm font-semibold text-slate-800">{{ t('vani-workflow::admin.form.then') }}</h2>
                    <p v-if="errors.actions" class="text-sm text-red-600">{{ errors.actions }}</p>
                    <Sortable v-model="form.actions" :disabled="!can.manage" :item-label="(step) => stepLabel(step.type)" v-slot="{ item: step, index, handle }">
                        <div class="rounded-md border border-slate-200 p-3">
                            <div class="mb-2 flex items-center gap-2">
                                <SortHandle v-bind="handle" />
                                <span class="text-sm font-medium">{{ t('vani-workflow::admin.form.step_n', { n: index + 1 }) }} · {{ stepLabel(step.type) }}</span>
                                <button v-if="can.manage" type="button" class="ml-auto text-xs text-red-600 hover:underline" @click="form.actions.splice(index, 1)">{{ t('vani-workflow::admin.form.remove') }}</button>
                            </div>
                            <div v-if="step.type === 'notify'" class="grid gap-3 sm:grid-cols-2">
                                <FormField :label="t('vani-workflow::admin.form.category')" :hint="t('vani-workflow::admin.form.category_hint')">
                                    <Select v-model="step.config.category as string" :options="[{ value: 'transactional', label: t('vani-workflow::admin.form.transactional') }, { value: 'marketing', label: t('vani-workflow::admin.form.marketing') }]" />
                                </FormField>
                                <div class="text-xs text-slate-500">
                                    <a v-if="step.notification_type" :href="`${urls.templates}?type=${step.notification_type}`" :class="secondaryButton" class="mb-2 inline-flex" target="_blank" rel="noopener">{{ t('vani-workflow::admin.form.edit_content') }}</a>
                                    <p v-else>{{ t('vani-workflow::admin.form.save_first') }}</p>
                                    <p>{{ t('vani-workflow::admin.form.variables') }} <code v-for="variable in catalog.variables" :key="variable" class="mr-1">{{ `\{\{ ${variable} \}\}` }}</code></p>
                                </div>
                            </div>
                            <div v-else-if="step.type === 'issue_voucher'" class="grid gap-3 sm:grid-cols-3">
                                <FormField :label="t('vani-workflow::admin.form.promotion')" :error="errors[`actions.${index}.config.promotion_id`]" :hint="catalog.promotions.length ? undefined : t('vani-workflow::admin.form.no_promotions')">
                                    <Select v-model="step.config.promotion_id as number" :options="catalog.promotions" :empty-label="t('vani-workflow::admin.form.choose')" :empty-value="null as never" />
                                </FormField>
                                <FormField :label="t('vani-workflow::admin.form.prefix')" :error="errors[`actions.${index}.config.prefix`]">
                                    <input v-model="step.config.prefix as string" :class="inputClass" maxlength="12" />
                                </FormField>
                                <FormField :label="t('vani-workflow::admin.form.valid_days')" :error="errors[`actions.${index}.config.valid_days`]">
                                    <input v-model.number="step.config.valid_days" type="number" min="1" max="365" :class="inputClass" />
                                </FormField>
                            </div>
                            <FormField v-else-if="step.type === 'tag' || step.type === 'untag'" :label="t('vani-workflow::admin.form.tag')" :error="errors[`actions.${index}.config.tag`]" :hint="t('vani-workflow::admin.form.tag_hint')">
                                <input v-model="step.config.tag as string" :class="inputClass" maxlength="40" list="vani-workflow-tags" @focus="suggestTags(step.config.tag as string)" @input="suggestTags(step.config.tag as string)" />
                            </FormField>
                            <FormField v-else-if="step.type === 'assign_group'" :label="t('vani-workflow::admin.form.group')" :error="errors[`actions.${index}.config.group_id`]" :hint="t('vani-workflow::admin.form.group_hint')">
                                <Select v-model="step.config.group_id as number" :options="catalog.groups" :empty-label="t('vani-workflow::admin.form.choose')" :empty-value="null as never" />
                            </FormField>
                            <FormField v-else-if="step.type === 'customer_note' || step.type === 'order_note'" :label="t('vani-workflow::admin.form.note')" :error="errors[`actions.${index}.config.note`]" :hint="t('vani-workflow::admin.form.note_hint')">
                                <textarea v-model="step.config.note as string" rows="2" maxlength="500" :class="inputClass" />
                            </FormField>
                            <FormField v-else-if="step.type === 'wait'" :label="t('vani-workflow::admin.form.hours')" :error="errors[`actions.${index}.config.hours`] ?? errors[`actions.${index}.type`]" :hint="t('vani-workflow::admin.form.wait_hint', { days: Math.round(Number(step.config.hours ?? 0) / 24 * 10) / 10 })">
                                <input v-model.number="step.config.hours" type="number" :min="catalog.wait.min" :max="catalog.wait.max" :class="inputClass" />
                            </FormField>
                            <p v-if="step.type !== 'wait' && errors[`actions.${index}.type`]" class="mt-1 text-sm text-red-600">{{ errors[`actions.${index}.type`] }}</p>
                        </div>
                    </Sortable>
                    <Select v-if="can.manage && form.actions.length < catalog.max_steps" v-model="newStep" :options="stepChoices" :placeholder="t('vani-workflow::admin.form.add_step')" :aria-label="t('vani-workflow::admin.form.add_step')" @change="addStep" />
                </AdminPanel>
            </div>

            <div class="space-y-4">
                <AdminPanel class="space-y-4">
                    <FormField :label="t('vani-workflow::admin.form.run_limit')" for="wf-limit" :error="errors.run_limit">
                        <Select id="wf-limit" v-model="form.run_limit" :options="catalog.run_limits" :disabled="!can.manage" />
                    </FormField>
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="form.active" type="checkbox" :disabled="!can.manage" />
                        {{ t('vani-workflow::admin.form.active') }}
                    </label>
                    <div v-if="can.manage" class="flex gap-2">
                        <button type="submit" :class="primaryButton" :disabled="form.processing">{{ t('vani-workflow::admin.form.save') }}</button>
                        <button v-if="urls.delete" type="button" :class="dangerButton" @click="destroy">{{ t('vani-workflow::admin.form.delete') }}</button>
                    </div>
                </AdminPanel>

                <AdminPanel class="space-y-3" data-workflow-dry-run>
                    <h2 class="text-sm font-semibold text-slate-800">{{ t('vani-workflow::admin.form.dry_run') }}</h2>
                    <p class="text-xs text-slate-500">{{ t('vani-workflow::admin.form.dry_run_help') }}</p>
                    <div class="flex gap-2">
                        <input v-model="dryLookup" :class="inputClass" :placeholder="trigger.lookup" :aria-label="trigger.lookup" />
                        <button type="button" :class="secondaryButton" :disabled="dryRunning || !dryLookup" @click="dryRun">{{ t('vani-workflow::admin.form.run_dry') }}</button>
                    </div>
                    <FormField v-if="form.trigger === 'shipment_status_changed'" :label="t('vani-workflow::admin.form.dry_shipment_to')">
                        <Select v-model="dryEvent.shipment_to" :options="catalog.shipment_statuses" />
                    </FormField>
                    <FormField v-if="form.trigger === 'order_cancelled'" :label="t('vani-workflow::admin.form.dry_reason')">
                        <input v-model="dryEvent.reason" :class="inputClass" maxlength="190" />
                    </FormField>
                    <p v-if="dryError" class="text-sm text-red-600">{{ dryError }}</p>
                    <div v-if="dryResult" class="space-y-2 text-sm" data-workflow-dry-result>
                        <p v-if="!dryResult.found" class="text-amber-700">{{ t('vani-workflow::admin.form.not_found') }}</p>
                        <template v-else>
                            <ul class="space-y-1">
                                <li v-for="row in dryResult.conditions" :key="row.type" class="flex items-start gap-2">
                                    <StatusBadge :label="t(row.passed ? 'vani-workflow::admin.form.true' : 'vani-workflow::admin.form.false')" :tone="row.passed ? 'success' : 'danger'" />
                                    <span>{{ row.label }}<span v-if="row.actual" class="text-slate-500"> ({{ row.actual }})</span></span>
                                </li>
                            </ul>
                            <p class="font-medium">{{ t(dryResult.passed ? 'vani-workflow::admin.form.would_run' : 'vani-workflow::admin.form.would_skip') }}</p>
                            <ol class="list-decimal space-y-1 pl-5">
                                <li v-for="(row, index) in dryResult.steps" :key="index" :class="row.will_run ? '' : 'text-slate-400'">{{ row.label }}<span v-if="row.note"> — {{ row.note }}</span></li>
                            </ol>
                        </template>
                    </div>
                </AdminPanel>
            </div>
        </form>
        <datalist id="vani-workflow-tags">
            <option v-for="option in tagSuggestions" :key="option.value" :value="option.value" :label="option.label" />
        </datalist>
    </div>
</template>
