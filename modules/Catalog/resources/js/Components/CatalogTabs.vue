<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { NavItem } from '../types';

defineProps<{ nav: NavItem[]; active: string }>();
</script>

<template>
    <div class="mb-6">
        <p class="mb-2 text-sm text-slate-500">Catalog</p>
        <nav class="flex gap-1 overflow-x-auto border-b border-slate-200" aria-label="Catalog">
            <Link
                v-for="item in nav"
                :key="item.key"
                :href="item.url"
                class="shrink-0 border-b-2 px-3 py-2 text-sm whitespace-nowrap"
                :class="item.key === active ? 'border-slate-900 font-medium text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-800'"
                :aria-current="item.key === active ? 'page' : undefined"
            >
                {{ item.label }}
            </Link>
        </nav>
    </div>
</template>
