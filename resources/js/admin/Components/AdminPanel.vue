<script setup lang="ts">
import { panelClass } from '@admin/styles';

withDefaults(defineProps<{ as?: 'div' | 'section' | 'aside' | 'form' }>(), { as: 'div' });
</script>

<template>
    <component :is="as" :class="panelClass">
        <slot />
    </component>
</template>
