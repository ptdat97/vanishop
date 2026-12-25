<script setup lang="ts">
/**
 * Menu cài đặt bảng của `DataTable`: chọn cột hiển thị (cột đầu và cột thao tác luôn hiện) và mật độ dòng. Lựa chọn lưu
 * theo nhân viên trên trình duyệt (`@admin/tableSettings`).
 */
import Icon from '@admin/Components/Icon.vue';
import { t } from '@admin/i18n';
import { optionClass, popupClass } from '@admin/styles';
import type { TableDensity } from '@admin/tableSettings';
import {
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuItemIndicator,
    DropdownMenuLabel,
    DropdownMenuPortal,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuRoot,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from 'reka-ui';

defineProps<{ columns: Array<{ key: string; label: string }>; hidden: string[]; density: TableDensity }>();
const emit = defineEmits<{ toggle: [key: string, visible: boolean]; density: [density: TableDensity]; reset: [] }>();

const labelClass = 'px-2 pt-2 pb-1 text-[11px] font-medium tracking-[0.08em] text-slate-500 uppercase';
</script>

<template>
    <DropdownMenuRoot :modal="false">
        <DropdownMenuTrigger
            class="inline-flex size-7 max-sm:size-11 items-center justify-center rounded text-slate-500 hover:bg-slate-200 hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-indigo-600"
            :aria-label="t('shared::admin.data_table.table_settings')"
            :title="t('shared::admin.data_table.table_settings')"
            data-table-settings
        >
            <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M4 6h16M4 12h16M4 18h16" />
                <circle cx="9" cy="6" r="1.5" fill="currentColor" />
                <circle cx="15" cy="12" r="1.5" fill="currentColor" />
                <circle cx="7" cy="18" r="1.5" fill="currentColor" />
            </svg>
        </DropdownMenuTrigger>
        <DropdownMenuPortal>
            <DropdownMenuContent :class="[popupClass, 'max-h-[70vh] min-w-52 overflow-y-auto p-1 normal-case tracking-normal']" align="end" :side-offset="4">
                <DropdownMenuLabel v-if="columns.length" :class="labelClass">{{ t('shared::admin.data_table.visible_columns') }}</DropdownMenuLabel>
                <DropdownMenuCheckboxItem
                    v-for="column in columns"
                    :key="column.key"
                    :class="optionClass"
                    :model-value="!hidden.includes(column.key)"
                    :data-column-toggle="column.key"
                    @select.prevent
                    @update:model-value="(visible: boolean) => emit('toggle', column.key, visible)"
                >
                    <DropdownMenuItemIndicator class="absolute left-2 text-indigo-700"><Icon name="check" class="size-4" /></DropdownMenuItemIndicator>
                    {{ column.label }}
                </DropdownMenuCheckboxItem>
                <!-- Điện thoại vẽ dòng thành thẻ: mật độ dòng không có tác dụng. -->
                <DropdownMenuSeparator v-if="columns.length" class="my-1 h-px bg-slate-200 max-sm:hidden" />
                <DropdownMenuLabel :class="labelClass" class="max-sm:hidden">{{ t('shared::admin.data_table.row_density') }}</DropdownMenuLabel>
                <DropdownMenuRadioGroup class="max-sm:hidden" :model-value="density" @update:model-value="(value) => emit('density', value === 'compact' ? 'compact' : 'comfortable')">
                    <DropdownMenuRadioItem v-for="option in ['comfortable', 'compact']" :key="option" :value="option" :class="optionClass" :data-density="option" @select.prevent>
                        <DropdownMenuItemIndicator class="absolute left-2 text-indigo-700"><Icon name="check" class="size-4" /></DropdownMenuItemIndicator>
                        {{ t(`shared::admin.data_table.density_${option}`) }}
                    </DropdownMenuRadioItem>
                </DropdownMenuRadioGroup>
                <template v-if="columns.length">
                    <DropdownMenuSeparator class="my-1 h-px bg-slate-200" />
                    <DropdownMenuItem :class="optionClass" data-columns-reset @select="emit('reset')">{{ t('shared::admin.data_table.reset_columns') }}</DropdownMenuItem>
                </template>
            </DropdownMenuContent>
        </DropdownMenuPortal>
    </DropdownMenuRoot>
</template>
