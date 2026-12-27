<script setup lang="ts">
import { inputClass } from '@admin/styles';
import type { SharedProps } from '@admin/types';
import { usePage } from '@inertiajs/vue3';
import { shallowRef, watch, type Component } from 'vue';

withDefaults(defineProps<{ label: string; disabled?: boolean; rows?: number; images?: boolean }>(), { images: true });
const model = defineModel<string | null>({ required: true });
const loaders = import.meta.glob<{ default: Component }>([
    '../../../../custom/plugin-base/*/Resources/js/AdminEditors/*.vue',
    '../../../../custom/plugin/*/Resources/js/AdminEditors/*.vue',
]);
const page = usePage<SharedProps>();
const editor = shallowRef<Component>();

watch(() => page.props.richTextEditor, async (key, _, onCleanup) => {
    editor.value = undefined;
    const match = key?.match(/^([a-zA-Z0-9_-]+)\/([a-zA-Z0-9_-]+)$/);
    if (!match) return;
    const file = `${match[1]}/Resources/js/AdminEditors/${match[2]}.vue`;
    const load = loaders[`../../../../custom/plugin-base/${file}`] ?? loaders[`../../../../custom/plugin/${file}`];
    if (!load) return;
    let current = true;
    onCleanup(() => { current = false; });
    try {
        const component = await load();
        if (current) editor.value = component.default;
    } catch {
        // Fallback textarea remains editable if an editor chunk cannot load.
    }
}, { immediate: true });
</script>

<template>
    <component v-if="editor" :is="editor" v-model="model" :label="label" :disabled="disabled" :images="images" />
    <textarea v-else v-model="model" :aria-label="label" :disabled="disabled" :rows="rows ?? 6" :class="inputClass" data-rich-text-fallback />
</template>
