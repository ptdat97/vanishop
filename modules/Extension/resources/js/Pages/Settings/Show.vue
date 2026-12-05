<script setup lang="ts">
import { t } from '@admin/i18n';
import PageHeader from '@admin/Components/PageHeader.vue';
import { secondaryButton } from '@admin/styles';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import SettingsForm, { type SettingField } from '../../Components/SettingsForm.vue';

defineProps<{
    baseUrl: string;
    action: string;
    namespace: string;
    title: string;
    fields: SettingField[];
    actions: { label: string; url: string }[];
}>();

const running = ref(false);
function runAction(url: string): void {
    running.value = true;
    router.post(url, {}, { preserveScroll: true, onFinish: () => (running.value = false) });
}
</script>

<template>
    <div>
        <Head :title="t('extension::admin.settings_show.settings_title', { title })" />
        <PageHeader :title="title">
            <Link :href="baseUrl" :class="secondaryButton" data-settings-back>{{ t('extension::admin.settings_show.back_list') }}</Link>
        </PageHeader>

        <SettingsForm :action="action" :namespace="namespace" :fields="fields">
            <template #actions>
                <button
                    v-for="operation in actions"
                    :key="operation.url"
                    type="button"
                    :class="secondaryButton"
                    :disabled="running"
                    :title="t('extension::admin.settings_show.save_before_action')"
                    @click="runAction(operation.url)"
                >
                    {{ operation.label }}
                </button>
            </template>
        </SettingsForm>
    </div>
</template>
