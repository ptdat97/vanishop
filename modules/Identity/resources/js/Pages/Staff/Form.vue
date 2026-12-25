<script setup lang="ts">
import { t } from '@admin/i18n';
import { useAdminForm } from '@admin/forms';
import FormField from '@admin/Components/FormField.vue';
import FormSaveBar from '@admin/Components/FormSaveBar.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Select from '@admin/Components/Select.vue';
import { confirmAction } from '@admin/confirm';
import { recordOptions } from '@admin/options';
import { dangerButton, inputClass, secondaryButton } from '@admin/styles';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

type Assignment = { role_id: number | null };

const props = defineProps<{
    baseUrl: string;
    labels: { staff_status: Record<string, string> };
    staff: null | { id: number; name: string; email: string; phone: string | null; status: string; last_login_at: string | null; is_self: boolean };
    assignments: Assignment[];
    roles: Array<{ id: number; code: string; name: string }>;
}>();

const { form, save } = useAdminForm({
    name: props.staff?.name ?? '',
    email: props.staff ? undefined : '',
    assignments: props.assignments.map((assignment) => ({ ...assignment })) as Assignment[],
});

function addAssignment(): void {
    form.assignments.push({ role_id: props.roles[0]?.id ?? null });
}

function submit(): void {
    if (props.staff) {
        save('put', `${props.baseUrl}/${props.staff.id}`);
    } else {
        save('post', props.baseUrl);
    }
}

async function action(path: string, confirm?: { title: string; message: string; confirmLabel: string }): Promise<void> {
    if (props.staff && (!confirm || (await confirmAction({ ...confirm, tone: 'danger' })) !== false)) {
        router.post(`${props.baseUrl}/${props.staff.id}/${path}`, {}, { preserveScroll: true });
    }
}
// Lỗi nghiệp vụ (tự khoá mình, Owner cuối cùng…) — cả từ form lẫn nút khoá/xoá.
const errors = computed(() => usePage().props.errors as Record<string, string>);
</script>

<template>
    <Head :title="staff ? t('identity::admin.staff_form.staff_name', { name: staff.name }) : t('identity::admin.staff_form.invite_staff')" />
    <PageHeader :back-url="baseUrl" :title="staff ? t('identity::admin.staff_form.staff_name', { name: staff.name }) : t('identity::admin.staff_form.invite_staff')" :subtitle="staff ? `${staff.email}${staff.phone ? ` · ${staff.phone}` : ''} · ${labels.staff_status[staff.status] ?? staff.status}` : t('identity::admin.staff_form.staff_receive_email_set_their')">
        <template v-if="staff && !staff.is_self">
            <button v-if="staff.status === 'invited'" :class="secondaryButton" @click="action('resend-invite')">{{ t('identity::admin.staff_form.resend_invitation') }}</button>
            <button v-if="staff.status !== 'locked'" :class="dangerButton" @click="action('lock', { title: t('identity::admin.staff_form.lock_staff_member'), message: t('identity::admin.staff_form.staff_member_signed_out_cannot'), confirmLabel: t('identity::admin.staff_form.lock') })">{{ t('identity::admin.staff_form.lock') }}</button>
            <button v-else :class="secondaryButton" @click="action('unlock')">{{ t('identity::admin.staff_form.unlock') }}</button>
        </template>
    </PageHeader>


    <form id="staff-form" class="max-w-3xl space-y-4 rounded-lg border border-slate-200 bg-white p-5" @submit.prevent="submit">
        <div class="grid gap-4 sm:grid-cols-2">
            <FormField :label="t('identity::admin.staff_form.full_name')" :error="form.errors.name" required><input v-model="form.name" :class="inputClass" /></FormField>
            <FormField v-if="!staff" label="Email" :error="form.errors.email" required><input v-model="form.email" type="email" :class="inputClass" /></FormField>
        </div>

        <fieldset :disabled="staff?.is_self">
            <legend class="mb-2 text-sm font-medium text-slate-700">{{ t('identity::admin.staff_form.roles') }}</legend>
            <p v-if="staff?.is_self" class="mb-2 text-xs text-slate-500">{{ t('identity::admin.staff_form.you_cannot_change_own_roles') }}</p>
            <div v-for="(assignment, index) in form.assignments" :key="index" class="mb-2 flex flex-wrap gap-2">
                <div class="w-56"><Select v-model="assignment.role_id" :options="recordOptions(roles, (role) => role.name)" :aria-label="t('identity::admin.staff_form.roles')" :disabled="staff?.is_self" /></div>
                <button type="button" :class="secondaryButton" @click="form.assignments.splice(index, 1)">{{ t('identity::admin.staff_form.remove') }}</button>
            </div>
            <p v-for="(message, key) in form.errors" v-show="String(key).startsWith('assignments')" :key="key" class="text-sm text-red-600">{{ message }}</p>
            <button type="button" :class="secondaryButton" @click="addAssignment">{{ t('identity::admin.staff_form.add_role') }}</button>
        </fieldset>

    </form>

    <FormSaveBar form="staff-form" :processing="form.processing" :dirty="form.isDirty" :save-label="staff ? undefined : t('identity::admin.staff_form.send_invitation')" />
</template>
