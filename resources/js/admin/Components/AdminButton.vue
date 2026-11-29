<script setup lang="ts">
import { actionFocusClass, dangerButton, primaryButton, secondaryButton } from '@admin/styles';
import { Primitive } from 'reka-ui';

const textButtonClass = `${actionFocusClass} underline-offset-2 hover:underline`;
const variants = {
    primary: primaryButton,
    secondary: secondaryButton,
    danger: dangerButton,
    text: `${textButtonClass} text-indigo-600`,
    muted: `${textButtonClass} text-slate-500 hover:text-slate-900`,
    'danger-text': `${textButtonClass} text-red-700`,
    plain: actionFocusClass,
};

withDefaults(defineProps<{
    variant?: keyof typeof variants;
    type?: 'button' | 'submit' | 'reset';
    asChild?: boolean;
}>(), {
    variant: 'secondary',
    type: 'button',
});
</script>

<template>
    <Primitive as="button" :as-child="asChild" :type="asChild ? undefined : type" :class="variants[variant]">
        <slot />
    </Primitive>
</template>
