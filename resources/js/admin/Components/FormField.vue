<script setup lang="ts">
import { t } from '@admin/i18n';
import { onMounted, onUpdated, ref, useId } from 'vue';

/**
 * Ô của form Admin: nhãn, gợi ý, lỗi. Tự gắn nhãn với ô nhập trong slot (bấm nhãn đưa con trỏ vào ô, trình đọc màn hình đọc
 * nhãn), nối gợi ý/lỗi qua `aria-describedby`, đặt `aria-invalid` khi có lỗi. Slot nhiều ô (nhóm checkbox…) thành
 * `role="group"` mang nhãn. `required`: dấu * đỏ cạnh nhãn và `aria-required` — đánh dấu đúng theo luật `required` của server.
 * `for`: id ô nhập khi cần chỉ định rõ (mặc định tự tìm).
 */
const props = defineProps<{ label: string; error?: string; hint?: string; for?: string; required?: boolean }>();

const id = useId();
const labelId = `${id}-label`;
const hintId = `${id}-hint`;
const errorId = `${id}-error`;
const root = ref<HTMLElement | null>(null);
const labelFor = ref<string | undefined>(props.for);

const CONTROLS = 'input:not([type="hidden"]), textarea, select, [role="combobox"], [role="textbox"], [contenteditable="true"]';
const LABELABLE = new Set(['INPUT', 'TEXTAREA', 'SELECT', 'BUTTON']);

function link(): void {
    const container = root.value?.querySelector<HTMLElement>('[data-form-field-control]');
    if (!container) {
        return;
    }
    const controls = props.for
        ? [document.getElementById(props.for)].filter((element): element is HTMLElement => element !== null)
        : [...container.querySelectorAll<HTMLElement>(CONTROLS)];
    const described = [props.error ? errorId : props.hint ? hintId : null].filter(Boolean).join(' ');

    if (controls.length !== 1) {
        container.removeAttribute('role');
        if (controls.length > 1) {
            container.setAttribute('role', 'group');
            container.setAttribute('aria-labelledby', labelId);
        }
        labelFor.value = undefined;
        return;
    }

    const control = controls[0];
    if (LABELABLE.has(control.tagName)) {
        control.id ||= `${id}-control`;
        labelFor.value = control.id;
    } else if (!control.hasAttribute('aria-label')) {
        control.setAttribute('aria-labelledby', labelId);
    }
    toggle(control, 'aria-describedby', described);
    toggle(control, 'aria-invalid', props.error ? 'true' : '');
    toggle(control, 'aria-required', props.required ? 'true' : '');
}

function toggle(element: HTMLElement, name: string, value: string): void {
    if (value) {
        element.setAttribute(name, value);
    } else {
        element.removeAttribute(name);
    }
}

onMounted(link);
onUpdated(link);
</script>

<template>
    <div ref="root">
        <label :id="labelId" :for="labelFor" class="mb-1.5 block text-[13px] font-medium text-slate-700">
            {{ label }}<span v-if="required" class="ml-0.5 text-red-600" aria-hidden="true" data-required-mark>*</span>
            <span v-if="required" class="sr-only">{{ t('shared::admin.forms.required') }}</span>
        </label>
        <div data-form-field-control>
            <slot />
        </div>
        <p v-if="hint && !error" :id="hintId" class="mt-1 text-xs text-slate-500">{{ hint }}</p>
        <p v-if="error" :id="errorId" class="mt-1 text-sm text-red-600">{{ error }}</p>
    </div>
</template>
