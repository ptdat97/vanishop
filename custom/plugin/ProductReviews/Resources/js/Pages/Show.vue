<script setup lang="ts">
import { t } from '@admin/i18n';
import { confirmAction, promptFields } from '@admin/confirm';
import AdminButton from '@admin/Components/AdminButton.vue';
import AdminPanel from '@admin/Components/AdminPanel.vue';
import FormField from '@admin/Components/FormField.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { inputClass } from '@admin/styles';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Status = 'pending' | 'published' | 'rejected' | 'hidden';

const props = defineProps<{
    review: {
        id: number;
        product: string;
        variant: string | null;
        order_number: string;
        order_url: string | null;
        author: string;
        rating: number;
        title: string | null;
        body: string;
        fit: string | null;
        status: Status;
        status_label: string;
        reject_reason: string | null;
        reply: string | null;
        photos: Array<{ url: string; thumb_url: string; remove_url: string | null }>;
        created_at: string;
        edited_at: string | null;
    };
    history: Array<{ id: number; action: string; by: string; note: string | null; at: string }>;
    urls: Record<'index', string> & Record<'publish' | 'reject' | 'hide' | 'reply', string | null>;
}>();

const tones: Record<Status, 'warning' | 'success' | 'danger' | 'neutral'> = { pending: 'warning', published: 'success', rejected: 'danger', hidden: 'neutral' };
const title = computed(() => (props.review.variant ? `${props.review.product} · ${props.review.variant}` : props.review.product));
const busy = ref(false);
const options = { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) };
const form = useForm({ reply: props.review.reply ?? '' });

async function reject(): Promise<void> {
    const answer = await promptFields({
        title: t('vani-product-reviews::admin.show.reject'),
        message: t('vani-product-reviews::admin.show.reject_message'),
        tone: 'danger',
        fields: [{ key: 'reason', label: t('vani-product-reviews::admin.show.reason'), maxlength: 255 }],
    });
    if (answer !== false && props.urls.reject) router.post(props.urls.reject, answer, options);
}
async function hide(): Promise<void> {
    if (props.urls.hide && (await confirmAction({ title: t('vani-product-reviews::admin.show.hide'), message: t('vani-product-reviews::admin.show.hide_confirm') })) !== false) {
        router.post(props.urls.hide, {}, options);
    }
}
async function removePhoto(url: string): Promise<void> {
    if ((await confirmAction({ title: t('vani-product-reviews::admin.show.remove_photo'), message: t('vani-product-reviews::admin.show.remove_photo_confirm'), tone: 'danger' })) !== false) {
        router.delete(url, options);
    }
}
</script>

<template>
    <div>
        <Head :title="title" />
        <PageHeader :title="title" :subtitle="`${review.author} · ${review.created_at}`" :back-url="urls.index">
            <template #badges><StatusBadge :label="review.status_label" :tone="tones[review.status]" /></template>
            <AdminButton v-if="urls.hide && review.status === 'published'" :disabled="busy" @click="hide">{{ t('vani-product-reviews::admin.show.hide') }}</AdminButton>
            <AdminButton v-if="urls.reject && review.status === 'pending'" variant="danger" :disabled="busy" @click="reject">{{ t('vani-product-reviews::admin.show.reject') }}</AdminButton>
            <AdminButton v-if="urls.publish && review.status !== 'published'" variant="primary" :disabled="busy" @click="router.post(urls.publish, {}, options)">{{ t('vani-product-reviews::admin.show.publish') }}</AdminButton>
        </PageHeader>
        <div class="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <div class="space-y-6">
                <AdminPanel class="space-y-3 p-5 text-sm">
                    <p class="text-base">{{ t('vani-product-reviews::admin.stars', { count: review.rating }) }}<span v-if="review.fit" class="text-slate-500"> · {{ t('vani-product-reviews::admin.show.fit', { fit: review.fit }) }}</span></p>
                    <p v-if="review.title" class="font-medium">{{ review.title }}</p>
                    <p class="whitespace-pre-line">{{ review.body }}</p>
                    <div v-if="review.photos.length" class="flex flex-wrap gap-3">
                        <div v-for="photo in review.photos" :key="photo.url" class="text-center">
                            <a :href="photo.url" target="_blank" rel="noopener"><img :src="photo.thumb_url" :alt="t('vani-product-reviews::admin.show.photo')" class="size-28 rounded object-cover" /></a>
                            <AdminButton v-if="photo.remove_url" variant="danger-text" class="text-xs" :disabled="busy" @click="removePhoto(photo.remove_url)">{{ t('vani-product-reviews::admin.show.remove_photo') }}</AdminButton>
                        </div>
                    </div>
                    <p v-if="review.edited_at" class="text-xs text-slate-500">{{ t('vani-product-reviews::admin.show.edited_at', { at: review.edited_at }) }}</p>
                    <p v-if="review.reject_reason" class="text-red-700">{{ t('vani-product-reviews::admin.show.reject_reason', { reason: review.reject_reason }) }}</p>
                    <p>
                        <Link v-if="review.order_url" :href="review.order_url" class="text-indigo-600 hover:underline">{{ t('vani-product-reviews::admin.show.open_order', { number: review.order_number }) }}</Link>
                        <span v-else>{{ t('vani-product-reviews::admin.show.open_order', { number: review.order_number }) }}</span>
                    </p>
                </AdminPanel>
                <AdminPanel v-if="urls.reply" as="form" class="space-y-3 p-5" @submit.prevent="form.post(urls.reply, { preserveScroll: true })">
                    <FormField :label="t('vani-product-reviews::admin.show.reply')" :hint="t('vani-product-reviews::admin.show.reply_hint')" :error="form.errors.reply">
                        <textarea v-model="form.reply" rows="4" maxlength="2000" :class="[inputClass, 'w-full']" />
                    </FormField>
                    <AdminButton type="submit" variant="primary" :disabled="form.processing">{{ t('vani-product-reviews::admin.show.save_reply') }}</AdminButton>
                </AdminPanel>
            </div>
            <AdminPanel v-if="history.length" as="aside" class="self-start p-5 text-sm">
                <h2 class="mb-3 font-medium">{{ t('vani-product-reviews::admin.show.history') }}</h2>
                <ul class="space-y-3">
                    <li v-for="event in history" :key="event.id">
                        {{ event.action }}<span v-if="event.note">: {{ event.note }}</span>
                        <div class="text-xs text-slate-500">{{ event.by }} · {{ event.at }}</div>
                    </li>
                </ul>
            </AdminPanel>
        </div>
    </div>
</template>
