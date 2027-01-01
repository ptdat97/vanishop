/**
 * Class Tailwind dùng chung cho form Admin (token màu/bo góc/bóng trong resources/css/admin.css): nút chính xanh dương, nút phụ
 * nền trắng, nút nguy hiểm đỏ; ô nhập đang gõ có viền và quầng xanh.
 */
export const panelClass = 'rounded-lg border border-slate-200 bg-white shadow-xs';
export const actionFocusClass = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600';
/** Rộng 100% theo mặc định (`.vani-control` trong admin.css); trang đặt `w-*`/`sm:w-*` cạnh `inputClass` thì thắng, trên điện thoại luôn 100%. */
export const controlClass = 'vani-control rounded-md border border-slate-300 bg-white text-sm text-slate-900 transition focus-within:border-indigo-500 focus-within:ring-3 focus-within:ring-indigo-100';
export const inputClass =
    `${controlClass} px-3 py-2 placeholder:text-slate-400 hover:border-slate-400 focus:border-indigo-500 focus:outline-hidden disabled:bg-slate-50 disabled:text-slate-500`;

/**
 * Tầng z-index của lớp nổi trong Admin (cùng teleport vào body, nên không dựa vào thứ tự DOM — Dialog của trang mount lại sau
 * hộp xác nhận của layout khi điều hướng Inertia):
 *   50 — Dialog / FullscreenDialog (popup lồng nhau: popup mở sau nằm sau trong DOM, nổi trên);
 *   60 — hộp xác nhận (ConfirmDialog) và thông báo (Toaster): trên mọi popup;
 *   70 — danh sách thả xuống, gợi ý, lịch (`popupClass`): trên cả hộp xác nhận (ô chọn trong hộp xác nhận).
 */
export const popupSurfaceClass = 'z-[70] rounded-md border border-slate-200 bg-white';
export const popupClass = `${popupSurfaceClass} shadow-lg`;
export const optionClass =
    'relative flex cursor-pointer items-center rounded py-1.5 max-sm:py-2.5 pr-3 pl-7 text-sm text-slate-700 outline-none select-none data-disabled:cursor-not-allowed data-disabled:opacity-50 data-highlighted:bg-indigo-50 data-highlighted:text-indigo-700';

const buttonClass = `${actionFocusClass} inline-flex items-center justify-center gap-2 rounded-md border px-4 py-2 text-sm font-medium transition-colors disabled:opacity-50`;
export const primaryButton =
    `${buttonClass} border-indigo-600 bg-indigo-600 text-white shadow-xs hover:border-indigo-700 hover:bg-indigo-700`;
export const secondaryButton =
    `${buttonClass} border-slate-300 bg-white text-slate-700 shadow-xs hover:border-slate-400 hover:bg-slate-50 hover:text-slate-900`;
/** Nút phụ cỡ nhỏ trong dòng/thẻ: ghép với một class nút ở trên; trên điện thoại cao 40px để dễ bấm. */
export const compactButton = '!px-2.5 !py-1 text-xs max-sm:min-h-10 max-sm:!px-3.5';
export const dangerButton =
    `${buttonClass} border-red-200 bg-white text-red-700 hover:border-red-300 hover:bg-red-50`;
