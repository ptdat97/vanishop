<script setup lang="ts">
import AdminButton from '@admin/Components/AdminButton.vue';
import Offcanvas from '@admin/Components/Offcanvas.vue';
import FormField from '@admin/Components/FormField.vue';
import MultiSelect from '@admin/Components/MultiSelect.vue';
import Select from '@admin/Components/Select.vue';
import { t } from '@admin/i18n';
import { labelOptions } from '@admin/options';
import { inputClass } from '@admin/styles';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{ url: string; ids: number[]; labels: string[]; assignees: Record<string, string> }>();
const emit = defineEmits<{ saved: [] }>();
const open = ref(false);
const form = useForm({ ids: [] as number[], assignee: '', labels: '', remove_labels: [] as string[] });
const addLabels = computed(() => form.labels.split('\n').map((label) => label.trim()).filter(Boolean));
const hasChanges = computed(() => form.assignee !== '' || addLabels.value.length > 0 || form.remove_labels.length > 0);
const assigneeOptions = computed(() => [{ value: 'unassigned', label: t('ordering::admin.order_work.unassigned') }, ...labelOptions(props.assignees)]);
const labelChoices = computed(() => props.labels.map((label) => ({ value: label, label })));

function start(): void {
    form.resetAndClearErrors();
    form.ids = [...props.ids];
    open.value = true;
}

function submit(): void {
    if (!hasChanges.value || form.processing) return;

    form.transform(({ ids, assignee, remove_labels }) => ({
        ids,
        ...(assignee === '' ? {} : { assignee_id: assignee === 'unassigned' ? null : Number(assignee) }),
        add_labels: addLabels.value,
        remove_labels,
    })).post(props.url, {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            emit('saved');
        },
    });
}
</script>

<template>
    <div>
        <AdminButton :disabled="!ids.length || form.processing" data-bulk-order-work @click="start">{{ t('ordering::admin.order_work.title') }}</AdminButton>
        <Offcanvas
            v-model:open="open"
            :title="t('ordering::admin.order_work.title')"
            :subtitle="t('ordering::admin.orders_index.count_orders_current_page_selected', { count: form.ids.length })"
        >
            <form id="order-work-form" class="space-y-4" @submit.prevent="submit">
                <FormField for="order-work-assignee" :label="t('ordering::admin.order_work.assignee')">
                    <Select id="order-work-assignee" v-model="form.assignee" :options="assigneeOptions" :empty-label="t('ordering::admin.order_work.keep_assignee')" :disabled="form.processing" />
                </FormField>
                <FormField for="order-work-add-labels" :label="t('ordering::admin.order_work.add_labels')" :hint="t('ordering::admin.order_work.add_hint')">
                    <textarea id="order-work-add-labels" v-model="form.labels" :class="inputClass" rows="3" :disabled="form.processing" />
                </FormField>
                <FormField v-if="labelChoices.length" for="order-work-remove-labels" :label="t('ordering::admin.order_work.remove_labels')">
                    <MultiSelect id="order-work-remove-labels" v-model="form.remove_labels" :options="labelChoices" :disabled="form.processing" />
                </FormField>
                <ul v-if="form.hasErrors" role="alert" class="space-y-1 text-sm text-red-600">
                    <li v-for="(message, key) in form.errors" :key="key">{{ message }}</li>
                </ul>
            </form>
            <template #footer="{ close }">
                <AdminButton type="submit" form="order-work-form" variant="primary" :disabled="!hasChanges || form.processing">{{ t('ordering::admin.order_work.save') }}</AdminButton>
                <AdminButton :disabled="form.processing" @click="close">{{ t('ordering::admin.order_work.cancel') }}</AdminButton>
            </template>
        </Offcanvas>
    </div>
</template>
