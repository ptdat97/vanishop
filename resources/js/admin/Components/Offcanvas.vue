<script setup lang="ts">
import Dialog from './Dialog.vue';

/**
 * Bảng trượt (off-canvas) dùng chung của Admin: mở từ cạnh phải, cao hết màn hình — để sửa một mục mà vẫn thấy ngữ cảnh phía
 * sau (vd. ảnh của một SKU trên ma trận biến thể):
 *   <Offcanvas v-model:open="open" title="Ảnh của Đen / S" subtitle="SKU-ĐEN-S">
 *       …nội dung…
 *       <template #footer="{ close }">…nút chính… <AdminButton @click="close">Huỷ</AdminButton></template>
 *   </Offcanvas>
 * Dùng cho biểu mẫu thao tác phụ của một trang (nhập file, thao tác hàng loạt, hoàn tiền…): danh sách phía sau vẫn thấy,
 * nút chính nằm ở footer cố định. Popup giữa màn hình (Dialog medium/large) để xem ảnh/thư viện; hỏi lại dùng confirmAction.
 * Esc/×/bấm ra nền → đóng, focus trap, trả focus, khoá cuộn, `dirty`, `keepMounted`: xem Dialog. Lồng trong popup khác được
 * (vd. trong FullscreenDialog); hộp xác nhận và danh sách thả xuống luôn nổi trên (tầng z-index ở styles.ts).
 */
withDefaults(defineProps<{ title: string; subtitle?: string; dirty?: boolean; keepMounted?: boolean }>(), { subtitle: undefined, dirty: false, keepMounted: false });
const open = defineModel<boolean>('open', { default: false });
</script>

<template>
    <Dialog v-model:open="open" :title="title" :subtitle="subtitle" :dirty="dirty" :keep-mounted="keepMounted" size="offcanvas">
        <template #default="{ close }"><slot :close="close" /></template>
        <template v-if="$slots.actions" #actions><slot name="actions" /></template>
        <template v-if="$slots.footer" #footer="{ close }"><slot name="footer" :close="close" /></template>
    </Dialog>
</template>
