<script setup lang="ts">
import AdminButton from '@admin/Components/AdminButton.vue';
import Dialog from '@admin/Components/Dialog.vue';
import FormField from '@admin/Components/FormField.vue';
import MediaPicker from '@admin/Components/Media/MediaPicker.vue';
import { t } from '@admin/i18n';
import { inputClass } from '@admin/styles';
import type { MediaItem, SharedProps } from '@admin/types';
import { usePage } from '@inertiajs/vue3';
import { Node } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import { computed, ref, watch } from 'vue';

const props = withDefaults(defineProps<{ label: string; disabled?: boolean; images?: boolean }>(), { images: true });
const model = defineModel<string | null>({ required: true });
const page = usePage<SharedProps>();
const canChooseImage = computed(() => props.images && Boolean(page.props.urls.media));
const picking = ref(false);
const editingLink = ref(false);
const link = ref('');
let linkSelection: { from: number; to: number } | undefined;
const revision = ref(0);
const label = (key: string) => t(`vani-tiptap-editor::admin.editor.${key}`);

const image = Node.create({
    name: 'image',
    group: 'block',
    atom: true,
    addAttributes: () => ({
        src: { default: null }, alt: { default: '' }, width: { default: null }, height: { default: null },
        'data-media-id': { default: null },
    }),
    parseHTML: () => [{ tag: 'img[src]' }],
    renderHTML: ({ HTMLAttributes }) => ['img', HTMLAttributes],
});

function html(value: string | null): string {
    if (!value || /<\/?[a-z][a-z0-9-]*(?=[\s\/>])[^>]*>/i.test(value)) return value ?? '';
    return value.split('\n').map((line) => {
        const text = document.createElement('span');
        text.textContent = line;
        return `<p>${text.innerHTML}</p>`;
    }).join('');
}

const tableNodes = [
    Node.create({ name: 'table', group: 'block', content: 'tableRow+', isolating: true, parseHTML: () => [{ tag: 'table' }], renderHTML: () => ['table', ['tbody', 0]] }),
    Node.create({ name: 'tableRow', content: '(tableCell | tableHead)+', parseHTML: () => [{ tag: 'tr' }], renderHTML: () => ['tr', 0] }),
    ...[ ['tableCell', 'td'], ['tableHead', 'th'] ].map(([name, tag]) => Node.create({
        name, content: 'block+', isolating: true,
        addAttributes: () => ({ colspan: { default: null }, rowspan: { default: null } }),
        parseHTML: () => [{ tag }],
        renderHTML: ({ HTMLAttributes }) => [tag, HTMLAttributes, 0],
    })),
];

const editor = useEditor({
    extensions: [StarterKit.configure({ link: { openOnClick: false, HTMLAttributes: { target: null, rel: null } } }), image, ...tableNodes],
    content: html(model.value),
    editable: !props.disabled,
    editorProps: { attributes: { 'aria-label': props.label, role: 'textbox', 'aria-multiline': 'true' } },
    onTransaction: () => { revision.value++; },
    onUpdate: ({ editor }) => { model.value = editor.isEmpty ? '' : editor.getHTML(); },
});

watch(model, (value) => {
    if (editor.value && editor.value.getHTML() !== value && !(editor.value.isEmpty && !value)) {
        editor.value.commands.setContent(html(value), { emitUpdate: false });
    }
});
watch(() => props.disabled, (disabled) => editor.value?.setEditable(!disabled, false));

const buttons = [
    { key: 'bold', active: 'bold', run: () => editor.value?.chain().focus().toggleBold().run() },
    { key: 'italic', active: 'italic', run: () => editor.value?.chain().focus().toggleItalic().run() },
    { key: 'strike', active: 'strike', run: () => editor.value?.chain().focus().toggleStrike().run() },
    { key: 'heading', active: 'heading', run: () => editor.value?.chain().focus().toggleHeading({ level: 2 }).run() },
    { key: 'bullet_list', active: 'bulletList', run: () => editor.value?.chain().focus().toggleBulletList().run() },
    { key: 'ordered_list', active: 'orderedList', run: () => editor.value?.chain().focus().toggleOrderedList().run() },
    { key: 'quote', active: 'blockquote', run: () => editor.value?.chain().focus().toggleBlockquote().run() },
    { key: 'code', active: 'codeBlock', run: () => editor.value?.chain().focus().toggleCodeBlock().run() },
];
const active = computed(() => {
    revision.value;
    return new Set(buttons.filter((button) => editor.value?.isActive(button.active)).map((button) => button.key));
});

function openLink(): void {
    if (!editor.value) return;
    const { from, to } = editor.value.state.selection;
    linkSelection = { from, to };
    link.value = (editor.value.getAttributes('link').href as string | undefined) ?? '';
    editingLink.value = true;
}

function saveLink(): void {
    if (!editor.value || !linkSelection) return;
    const href = link.value.trim();
    const chain = editor.value.chain().focus().setTextSelection(linkSelection).extendMarkRange('link');
    if (href) chain?.setLink({ href }).run();
    else chain?.unsetLink().run();
    editingLink.value = false;
}

function insertImages(items: MediaItem[]): void {
    const current = editor.value;
    if (!current || items.length === 0) return;
    current.chain().focus().insertContentAt(current.state.selection.to, items.map((item) => ({
        type: 'image',
        attrs: { src: item.url, alt: item.name, 'data-media-id': item.id, width: item.width, height: item.height },
    }))).run();
}
</script>

<template>
    <div class="overflow-hidden rounded border border-slate-300 bg-white" data-rich-text-editor>
        <div v-if="!disabled" role="toolbar" :aria-label="label('formatting')" class="flex flex-wrap gap-1 border-b border-slate-200 p-2">
            <AdminButton v-for="button in buttons" :key="button.key" variant="plain" class="rounded px-2 py-1 text-sm hover:bg-slate-100 aria-pressed:bg-slate-100" :aria-pressed="active.has(button.key)" @click="button.run">
                {{ label(button.key) }}
            </AdminButton>
            <AdminButton variant="plain" class="rounded px-2 py-1 text-sm hover:bg-slate-100" @mousedown.prevent @click="openLink">{{ label('link') }}</AdminButton>
            <AdminButton v-if="canChooseImage" variant="plain" class="rounded px-2 py-1 text-sm hover:bg-slate-100" @click="picking = true">{{ label('image') }}</AdminButton>
        </div>
        <EditorContent :editor="editor" class="vani-admin-prose min-h-36 p-3 text-sm [&_.tiptap]:min-h-32 [&_.tiptap]:outline-none [&_img]:h-auto [&_img]:max-w-full [&_h2]:text-xl [&_h2]:font-semibold [&_ul]:list-disc [&_ol]:list-decimal [&_ul]:ps-5 [&_ol]:ps-5 [&_a]:text-indigo-700 [&_a]:underline [&_blockquote]:border-s-2 [&_blockquote]:ps-3 [&_pre]:bg-slate-100 [&_td]:border [&_th]:border" />
        <MediaPicker v-if="canChooseImage" v-model:open="picking" :title="label('image')" @select="insertImages" />
        <Dialog v-model:open="editingLink" :title="label('link')">
            <div class="space-y-3 p-4">
                <FormField :label="label('url')">
                    <input v-model="link" :aria-label="label('url')" :class="inputClass" @keydown.enter.prevent="saveLink" />
                </FormField>
                <AdminButton variant="primary" @click="saveLink">{{ label('apply') }}</AdminButton>
            </div>
        </Dialog>
    </div>
</template>
