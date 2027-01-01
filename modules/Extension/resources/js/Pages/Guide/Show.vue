<script setup lang="ts">
import AdminButton from '@admin/Components/AdminButton.vue';
import AdminPanel from '@admin/Components/AdminPanel.vue';
import FormField from '@admin/Components/FormField.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import { t } from '@admin/i18n';
import { matchesSearch } from '@admin/search';
import { compactButton, inputClass, secondaryButton } from '@admin/styles';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

type GuideEntry = { key: string; number: number | null; title: string; url: string; text: string };

const props = defineProps<{
    documents: { title: string; sections: GuideEntry[] }[];
    section: { key: string; number: number | null; title: string; html: string; screens: { label: string; url: string }[] };
    translated: boolean;
}>();

const q = ref('');
/** Dưới `lg` mục lục thu gọn để thấy bài ngay; gõ tìm thì tự mở, mở một mục thì đóng lại. */
const contentsOpen = ref(false);
watch(q, (term) => (contentsOpen.value = term.trim() !== ''));
watch(
    () => props.section.key,
    () => (contentsOpen.value = false),
);
const shown = computed(() =>
    props.documents
        .map((document) => ({ ...document, sections: document.sections.filter((entry) => matchesSearch(`${entry.title} ${entry.text}`, q.value)) }))
        .filter((document) => document.sections.length > 0),
);

const all = computed(() => props.documents.flatMap((document) => document.sections));
const position = computed(() => all.value.findIndex((entry) => entry.key === props.section.key));
const previous = computed(() => all.value[position.value - 1]);
const next = computed(() => all.value[position.value + 1]);

function heading(entry: { number: number | null; title: string }): string {
    return entry.number === null ? entry.title : `${entry.number}. ${entry.title}`;
}

/** Link giữa các mục nằm trong HTML dựng sẵn: mở bằng Inertia, giữ nguyên bấm kèm phím để mở tab mới. */
function followLink(event: MouseEvent): void {
    const link = (event.target as HTMLElement).closest('a');
    if (!link || link.origin !== window.location.origin || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    router.visit(link.href);
}
</script>

<template>
    <div>
        <Head :title="`${section.title} · ${t('extension::admin.guide.title')}`" />
        <PageHeader :title="t('extension::admin.guide.title')" :subtitle="t('extension::admin.guide.subtitle')" />
        <p v-if="!translated" class="mb-4 text-sm text-slate-600" data-guide-untranslated>{{ t('extension::admin.guide.other_language') }}</p>

        <div class="grid items-start gap-6 lg:grid-cols-[18rem_minmax(0,1fr)]">
            <AdminPanel as="section" class="p-4 lg:sticky lg:top-20 lg:max-h-[calc(100dvh-6rem)] lg:overflow-y-auto">
                <FormField :label="t('extension::admin.guide.search')">
                    <input v-model="q" type="search" name="guide-search" :class="[inputClass, 'w-full']" autocomplete="off" />
                </FormField>
                <AdminButton class="mt-3 w-full lg:hidden" :aria-expanded="contentsOpen" aria-controls="guide-contents" data-guide-toggle @click="contentsOpen = !contentsOpen">
                    {{ t('extension::admin.guide.contents') }}
                </AdminButton>
                <nav id="guide-contents" class="mt-4 space-y-4 text-sm" :class="contentsOpen ? '' : 'max-lg:hidden'" :aria-label="t('extension::admin.guide.contents')" data-guide-contents>
                    <div v-for="document in shown" :key="document.title">
                        <h2 class="mb-1 px-2 text-xs font-semibold text-slate-500">{{ document.title }}</h2>
                        <Link
                            v-for="entry in document.sections"
                            :key="entry.key"
                            :href="entry.url"
                            preserve-state
                            class="block rounded-md px-2 py-1.5 max-sm:py-2.5"
                            :class="entry.key === section.key ? 'bg-indigo-50 font-medium text-indigo-700 no-underline' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900'"
                            :aria-current="entry.key === section.key ? 'page' : undefined"
                        >
                            {{ heading(entry) }}
                        </Link>
                    </div>
                    <p v-if="shown.length === 0" class="px-2 text-slate-600" role="status">{{ t('extension::admin.guide.no_match') }}</p>
                </nav>
            </AdminPanel>

            <AdminPanel as="section" class="min-w-0 p-5 sm:p-8" data-guide-article>
                <h2 class="text-xl font-semibold text-slate-900">{{ heading(section) }}</h2>
                <div v-if="section.screens.length > 0" class="mt-4 flex flex-wrap items-center gap-2 text-sm" data-guide-screens>
                    <span class="text-slate-600">{{ t('extension::admin.guide.screens') }}</span>
                    <Link v-for="screen in section.screens" :key="screen.url" :href="screen.url" :class="[secondaryButton, compactButton]">{{ screen.label }}</Link>
                </div>
                <!-- Markdown trong mã nguồn, HTML thô bị bỏ khi dựng (RichText::renderMarkdown). -->
                <div class="vani-guide mt-2 text-sm leading-6 text-slate-700" @click="followLink" v-html="section.html" />
                <div class="mt-8 flex flex-wrap justify-between gap-4 border-t border-slate-200 pt-4 text-sm">
                    <Link v-if="previous" :href="previous.url" preserve-state class="text-indigo-700 hover:underline">
                        <span class="block text-xs text-slate-500">{{ t('extension::admin.guide.previous') }}</span>{{ previous.title }}
                    </Link>
                    <Link v-if="next" :href="next.url" preserve-state class="ml-auto text-right text-indigo-700 hover:underline">
                        <span class="block text-xs text-slate-500">{{ t('extension::admin.guide.next') }}</span>{{ next.title }}
                    </Link>
                </div>
            </AdminPanel>
        </div>
    </div>
</template>

<style scoped>
.vani-guide :deep(:is(p, ul, ol, pre, table)) {
    margin-top: 0.75rem;
}
.vani-guide :deep(h3) {
    margin-top: 1.75rem;
    font-size: 1rem;
    font-weight: 600;
    color: var(--color-slate-900);
}
.vani-guide :deep(strong) {
    font-weight: 600;
    color: var(--color-slate-900);
}
.vani-guide :deep(:is(ul, ol)) {
    padding-left: 1.25rem;
}
.vani-guide :deep(ul) {
    list-style: disc;
}
.vani-guide :deep(ol) {
    list-style: decimal;
}
.vani-guide :deep(li) {
    margin-top: 0.375rem;
}
.vani-guide :deep(a) {
    color: var(--color-indigo-700);
    text-decoration: underline;
}
/* Bảng rộng cuộn ngang trong khung, không đẩy cả trang trên điện thoại. */
.vani-guide :deep(table) {
    display: block;
    overflow-x: auto;
}
.vani-guide :deep(:is(th, td)) {
    min-width: 9rem;
    border: 1px solid var(--color-slate-200);
    padding: 0.5rem 0.75rem;
    text-align: left;
    vertical-align: top;
}
.vani-guide :deep(th) {
    background: var(--color-slate-50);
    font-weight: 600;
    color: var(--color-slate-900);
}
.vani-guide :deep(code) {
    border-radius: 0.25rem;
    background: var(--color-slate-100);
    padding: 0.1rem 0.3rem;
    font-size: 0.8125rem;
}
.vani-guide :deep(pre) {
    overflow-x: auto;
    border-radius: 0.375rem;
    background: var(--color-slate-100);
    padding: 0.75rem;
}
.vani-guide :deep(pre code) {
    padding: 0;
}
</style>
