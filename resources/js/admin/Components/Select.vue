<script setup lang="ts" generic="T extends string | number | boolean | null">
import Icon from '@admin/Components/Icon.vue';
import { t } from '@admin/i18n';
import { controlClass, popupSurfaceClass } from '@admin/styles';
import { SelectContent, SelectItem, SelectItemIndicator, SelectItemText, SelectPortal, SelectRoot, SelectTrigger, SelectValue, SelectViewport } from 'reka-ui';
import { computed } from 'vue';

/**
 * Chọn một giá trị (chuỗi, số, boolean). `emptyLabel` thêm lựa chọn rỗng ứng với `emptyValue` (mặc định chuỗi rỗng;
 * truyền `null` cho trường số tuỳ chọn). Reka chỉ nhận khoá chuỗi khác rỗng nên giá trị được đổi qua khoá nội bộ.
 */
const props = withDefaults(
    defineProps<{
        options: Array<{ value: T; label: string; disabled?: boolean }>;
        emptyLabel?: string;
        emptyValue?: T;
        placeholder?: string;
        id?: string;
        ariaLabel?: string;
        disabled?: boolean;
    }>(),
    { emptyLabel: undefined, emptyValue: '' as never, placeholder: undefined, id: undefined, ariaLabel: undefined },
);
const model = defineModel<T>({ required: true });
const emit = defineEmits<{ change: [value: T] }>();

const EMPTY = '__vani_empty__';
const keyOf = (value: T): string => (props.emptyLabel !== undefined && value === props.emptyValue ? EMPTY : `${typeof value}:${String(value)}`);
const items = computed(() => [
    ...(props.emptyLabel === undefined ? [] : [{ key: EMPTY, value: props.emptyValue as T, label: props.emptyLabel, disabled: false }]),
    ...props.options.map((option) => ({ key: keyOf(option.value), value: option.value, label: option.label, disabled: option.disabled ?? false })),
]);
const selected = computed({
    get: () => (items.value.some((item) => item.key === keyOf(model.value)) ? keyOf(model.value) : undefined),
    set: (key: string | undefined) => {
        const item = items.value.find((candidate) => candidate.key === key);
        if (item !== undefined) {
            model.value = item.value;
            emit('change', item.value);
        }
    },
});
</script>

<template>
    <SelectRoot v-model="selected" :disabled="disabled">
        <SelectTrigger
            :id="id"
            :aria-label="ariaLabel"
            :class="controlClass"
            class="group flex min-h-11 items-center justify-between gap-3 px-3 py-2 text-left focus-visible:outline-1 focus-visible:outline-offset-2 focus-visible:outline-slate-700 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-500 data-placeholder:text-slate-500"
        >
            <SelectValue :placeholder="placeholder ?? t('shared::admin.select.choose')" class="min-w-0 truncate" />
            <span
                aria-hidden="true"
                class="size-[7px] shrink-0 -translate-y-px rotate-45 border-r-[1.25px] border-b-[1.25px] border-current text-slate-500 group-data-[state=open]:translate-y-px group-data-[state=open]:rotate-[225deg] motion-safe:transition-transform"
            ></span>
        </SelectTrigger>
        <SelectPortal>
            <SelectContent
                position="popper"
                :side-offset="4"
                :class="popupSurfaceClass"
                class="flex max-h-[min(20rem,var(--reka-select-content-available-height))] w-(--reka-select-trigger-width) max-w-(--reka-select-content-available-width) flex-col overflow-hidden"
            >
                <SelectViewport class="min-h-0 overscroll-contain">
                    <SelectItem
                        v-for="item in items"
                        :key="item.key"
                        :value="item.key"
                        :disabled="item.disabled"
                        class="flex min-h-11 cursor-pointer items-center justify-between gap-2 px-3 py-2 text-sm leading-snug wrap-anywhere text-slate-900 outline-none select-none data-disabled:cursor-not-allowed data-disabled:opacity-60 data-highlighted:bg-slate-100 data-highlighted:outline-1 data-highlighted:-outline-offset-1 data-highlighted:outline-slate-500 data-highlighted:outline-solid data-[state=checked]:bg-slate-50"
                    >
                        <SelectItemText>{{ item.label }}</SelectItemText>
                        <SelectItemIndicator class="shrink-0 text-slate-700"><Icon name="check" class="size-4" /></SelectItemIndicator>
                    </SelectItem>
                </SelectViewport>
            </SelectContent>
        </SelectPortal>
    </SelectRoot>
</template>
