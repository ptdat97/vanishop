<script setup lang="ts">
import { t } from '@admin/i18n';
import { useAdminForm } from '@admin/forms';
import FormField from '@admin/Components/FormField.vue';
import FormSaveBar from '@admin/Components/FormSaveBar.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import { confirmAction } from '@admin/confirm';
import { inputClass } from '@admin/styles';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    baseUrl: string;
    role: null | { id: number; code: string; name: string; is_system: boolean; phone_login: boolean; permissions: string[]; assigned: boolean };
    groups: Array<{ key: string; permissions: Array<{ code: string; label: string }> }>;
    presets: Array<{ key: string; code: string; name: string; description: string; permissions: string[] }>;
    passwordOnly: string[];
}>();

const { form, save } = useAdminForm({
    code: props.role ? undefined : '',
    name: props.role?.name ?? '',
    permissions: [...(props.role?.permissions ?? [])],
    phone_login: props.role?.phone_login ?? false,
});

// Vai trò quản lý nhân viên phải đăng nhập bằng mật khẩu: bỏ chọn và khoá ô.
const passwordOnly = computed(() => form.permissions.some((code) => props.passwordOnly.includes(code)));
watch(passwordOnly, (locked) => {
    if (locked) {
        form.phone_login = false;
    }
});

// Vai trò mẫu: điền tên, mã và các quyền của mẫu (chỉ quyền đang có trong danh mục).
const known = computed(() => new Set(props.groups.flatMap((group) => group.permissions.map((permission) => permission.code))));
const chosenPreset = ref<string | null>(null);
function applyPreset(preset: { key: string; code: string; name: string; permissions: string[] }): void {
    chosenPreset.value = preset.key;
    form.name = preset.name;
    form.code = preset.code;
    form.permissions = preset.permissions.filter((code) => known.value.has(code));
}

function toggleGroup(codes: string[], checked: boolean): void {
    form.permissions = checked ? [...new Set([...form.permissions, ...codes])] : form.permissions.filter((code) => !codes.includes(code));
}

function submit(): void {
    if (props.role) {
        save('put', `${props.baseUrl}/${props.role.id}`);
    } else {
        save('post', props.baseUrl);
    }
}

async function destroy(): Promise<void> {
    if (props.role && (await confirmAction({ title: t('identity::admin.roles_form.delete_role_name', { name: props.role.name }), confirmLabel: t('identity::admin.roles_form.delete'), tone: 'danger' })) !== false) {
        router.delete(`${props.baseUrl}/${props.role.id}`);
    }
}
// Lỗi nghiệp vụ (tự khoá mình, Owner cuối cùng…) — cả từ form lẫn nút khoá/xoá.
const errors = computed(() => usePage().props.errors as Record<string, string>);
</script>

<template>
    <Head :title="role ? t('identity::admin.roles_form.role_name', { name: role.name }) : t('identity::admin.roles_form.add_role')" />
    <PageHeader :back-url="baseUrl" :title="role ? t('identity::admin.roles_form.role_name', { name: role.name }) : t('identity::admin.roles_form.add_role')" :subtitle="role?.is_system ? t('identity::admin.roles_form.system_role_cannot_edited') : undefined">
    </PageHeader>


    <section v-if="!role && presets.length" class="mb-4 max-w-3xl space-y-2" data-role-presets>
        <h2 class="text-sm font-semibold text-slate-900">{{ t('identity::admin.roles_form.start_from_preset') }}</h2>
        <p class="text-xs text-slate-500">{{ t('identity::admin.roles_form.preset_hint') }}</p>
        <div class="grid gap-2 sm:grid-cols-2">
            <button
                v-for="preset in presets"
                :key="preset.key"
                type="button"
                :class="['rounded-lg border p-3 text-left text-sm transition', chosenPreset === preset.key ? 'border-indigo-500 bg-indigo-50' : 'border-slate-200 bg-white hover:border-slate-300']"
                :aria-pressed="chosenPreset === preset.key"
                :data-role-preset="preset.key"
                @click="applyPreset(preset)"
            >
                <span class="block font-medium text-slate-900">{{ preset.name }}</span>
                <span class="mt-1 block text-xs text-slate-500">{{ preset.description }}</span>
                <span class="mt-1 block text-xs text-slate-400">{{ t('identity::admin.roles_form.preset_count', { count: preset.permissions.filter((code) => known.has(code)).length }) }}</span>
            </button>
        </div>
    </section>

    <form id="role-form" class="max-w-3xl space-y-4 rounded-lg border border-slate-200 bg-white p-5" @submit.prevent="submit">
        <fieldset :disabled="role?.is_system" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField :label="t('identity::admin.roles_form.name')" :error="form.errors.name" required><input v-model="form.name" :class="inputClass" /></FormField>
                <FormField v-if="!role" :label="t('identity::admin.roles_form.code')" :hint="t('identity::admin.roles_form.lowercase_letters_digits_example_kho')" :error="form.errors.code" required><input v-model="form.code" :class="inputClass" /></FormField>
            </div>
            <p v-if="role?.is_system && role.permissions.includes('*')" class="text-sm text-slate-600">{{ t('identity::admin.roles_form.full_access_every_current_permission') }}</p>
            <div v-else class="space-y-3">
                <p v-if="form.errors.permissions" class="text-sm text-red-600">{{ form.errors.permissions }}</p>
                <div v-for="group in groups" :key="group.key" class="rounded-md border border-slate-200 p-3">
                    <label class="mb-2 flex items-center gap-2 text-sm font-medium">
                        <input
                            type="checkbox"
                            :checked="group.permissions.every((permission) => form.permissions.includes(permission.code))"
                            @change="toggleGroup(group.permissions.map((permission) => permission.code), ($event.target as HTMLInputElement).checked)"
                        />
                        <span class="font-mono">{{ group.key }}</span>
                    </label>
                    <div class="grid gap-1 pl-6 sm:grid-cols-2">
                        <label v-for="permission in group.permissions" :key="permission.code" class="flex items-start gap-2 text-sm">
                            <input v-model="form.permissions" type="checkbox" :value="permission.code" class="mt-1" />
                            <span>{{ permission.label }} <span class="font-mono text-xs text-slate-400">{{ permission.code }}</span></span>
                        </label>
                    </div>
                </div>
                <div class="rounded-md border border-slate-200 p-3">
                    <label class="flex items-start gap-2 text-sm">
                        <input v-model="form.phone_login" type="checkbox" class="mt-1" :disabled="passwordOnly" data-role-phone-login />
                        <span>
                            <span class="font-medium">{{ t('identity::admin.roles_form.phone_login') }}</span>
                            <span class="mt-1 block text-xs text-slate-500">{{ passwordOnly ? t('identity::admin.roles_form.phone_login_locked') : t('identity::admin.roles_form.phone_login_hint') }}</span>
                        </span>
                    </label>
                    <p v-if="form.errors.phone_login" class="mt-1 text-sm text-red-600">{{ form.errors.phone_login }}</p>
                </div>
            </div>
        </fieldset>
    </form>

    <FormSaveBar v-if="!role?.is_system" form="role-form" :processing="form.processing" :dirty="form.isDirty" :deletable="!!role" :delete-label="t('identity::admin.roles_form.delete_role')" :delete-disabled="role?.assigned" :delete-hint="role?.assigned ? t('identity::admin.roles_form.role_assigned') : null" @delete="destroy" />
</template>
