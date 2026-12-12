/**
 * Toast giữa màn hình (<x-theme::toast>): mỗi lúc một thông báo, thông báo mới thay thông báo đang hiện.
 *   vani.toast.show(message, type = 'info', duration) → phần tử toast, hoặc null nếu trang không có mẫu
 *   vani.toast.dismiss(element?) → đóng toast đang hiện
 *   vani.toast.queue(message, type, duration) → như show nhưng chờ thông báo đang hiện đóng xong (không đè mất)
 * type: success | error | warning | info. message là chữ thuần: thẻ HTML hiện nguyên chữ, không được dựng.
 * duration (ms): mặc định 3000, lỗi / cảnh báo 6000, câu dài thì lâu hơn; 0 = chỉ đóng khi bấm nút. Rê chuột (lỗi / cảnh báo) hoặc focus vào toast thì
 * tạm dừng. Thành công / thông tin cho chạm xuyên qua xuống trang, trừ nút đóng.
 * Chuyển tab cũng tạm dừng; chạy tiếp phần thời gian còn lại. Esc khi đang focus trong toast thì đóng toast. Mở / đóng giỏ mini,
 * popup trong lúc toast đang hiện: toast vẫn ở lại, nằm trên cùng.
 */
const TYPES = ['success', 'error', 'warning', 'info'];

/** Chạy hiệu ứng đóng rồi gỡ phần tử; không có hiệu ứng nào chạy (giảm chuyển động, CSS theme con tắt) thì gỡ ngay. */
export function removeWithAnimation(element, closingClass) {
    element.classList.add(closingClass);
    Promise.allSettled(element.getAnimations().map((animation) => animation.finished)).then(() => element.remove());
}

/** Đếm giờ tạm dừng được: chạy tiếp phần còn lại, không đếm lại từ đầu. `delay` ≤ 0: không bao giờ hết giờ. */
function createTimer(delay, onEnd) {
    let remaining = delay;
    let startedAt = null;
    let id;
    const pause = () => {
        if (startedAt === null) return;
        clearTimeout(id);
        remaining -= performance.now() - startedAt;
        startedAt = null;
    };
    const resume = () => {
        if (delay <= 0 || startedAt !== null) return;
        startedAt = performance.now();
        id = setTimeout(onEnd, Math.max(0, remaining));
    };
    return { pause, resume };
}

/**
 * Đặt toast lên lớp trên cùng, trong <dialog> modal đang mở nếu có: phần ngoài dialog bị khoá (không bấm được, trình đọc màn
 * hình bỏ qua). Gọi lại khi dialog mở / đóng thì toast theo sang chỗ mới và nổi lên trên.
 */
function place(element) {
    ([...document.querySelectorAll('dialog:modal')].at(-1) ?? document.body).append(element);
    element.showPopover?.();
}

export function createToast() {
    const template = document.querySelector('template[data-vani-toast-template]');
    /** Toast đang hiện: { element, timer, focusBefore }. */
    let current = null;
    const waiting = [];

    const syncTimer = () => {
        if (!current) return;
        if (document.hidden || current.element.matches(':hover, :focus-within')) current.timer.pause();
        else current.timer.resume();
    };

    const dismiss = (element = current?.element) => {
        if (!element) return;
        if (element === current?.element) {
            const { timer, focusBefore } = current;
            timer.pause();
            current = null;
            if (element.contains(document.activeElement) && focusBefore?.isConnected) focusBefore.focus({ preventScroll: true });
        }
        removeWithAnimation(element, 'vani-toast-closing');
        if (!current && waiting.length) show(...waiting.shift());
    };

    const show = (message, type = 'info', duration = null) => {
        const element = template?.content.querySelector('[data-vani-toast]')?.cloneNode(true);
        if (!element) return null;
        const text = String(message ?? '');
        const kind = TYPES.includes(type) ? type : 'info';
        const urgent = kind === 'error' || kind === 'warning';
        const delay = duration ?? Math.max(urgent ? 6000 : 3000, text.length * 70);

        current?.timer.pause();
        current?.element.remove();
        const state = { element, timer: createTimer(delay, () => dismiss(element)), focusBefore: null };
        current = state;

        element.dataset.vaniToast = kind;
        element.setAttribute('role', kind === 'error' ? 'alert' : 'status');
        element.querySelectorAll('[data-vani-toast-icon]').forEach((icon) => icon.dataset.vaniToastIcon !== kind && icon.remove());
        place(element);
        // Điền chữ sau khi vùng role=status|alert đã có trên trang để trình đọc màn hình đọc.
        element.querySelector('[data-vani-toast-message]').textContent = text;

        element.querySelector('[data-vani-toast-close]')?.addEventListener('click', () => dismiss(element));
        element.addEventListener('pointerenter', syncTimer);
        element.addEventListener('pointerleave', syncTimer);
        element.addEventListener('focusin', (event) => {
            if (event.relatedTarget && !element.contains(event.relatedTarget)) state.focusBefore = event.relatedTarget;
            syncTimer();
        });
        element.addEventListener('focusout', () => queueMicrotask(syncTimer));
        element.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            // Chỉ đóng toast, không đóng luôn giỏ mini / popup chứa nó.
            event.preventDefault();
            event.stopPropagation();
            dismiss(element);
        });
        syncTimer();

        return element;
    };

    const queue = (...args) => {
        if (current) waiting.push(args);
        else show(...args);
    };

    const follow = (event) => {
        if (!current || !(event.target instanceof HTMLDialogElement)) return;
        current.element.classList.add('vani-toast-moved');
        place(current.element);
        syncTimer();
    };
    document.addEventListener('close', follow, true);
    document.addEventListener('toggle', (event) => event.newState === 'open' && follow(event), true);
    document.addEventListener('visibilitychange', syncTimer);

    return { show, queue, dismiss };
}

/**
 * Thông báo server in sẵn cho trang (`[data-vani-notification-toast]`: flash, lỗi nghiệp vụ) → toast. CSS ẩn bản in sẵn khi
 * trình duyệt bật JS; tắt JS thì khách đọc bản in trong trang. Lỗi ở lại tới khi khách đóng.
 */
export function mountPageToasts(toast) {
    document.querySelectorAll('[data-vani-notification-toast] [data-vani-notification]').forEach((item) => {
        const type = item.dataset.vaniNotification;
        const text = item.querySelector('p')?.textContent.trim() ?? '';
        item.remove();
        if (text) pageToast(toast, text, type);
    });
}

/** Toast của trang; bỏ qua khi trang đã có sẵn đúng câu lỗi đó tại chỗ (form đăng nhập, tóm tắt lỗi checkout…). */
export function pageToast(toast, text, type) {
    const inline = type === 'error' && [...document.querySelectorAll('main [role="alert"]')].some((alert) => !alert.hidden && alert.textContent.includes(text));
    if (!inline) toast.queue(text, type, type === 'error' ? 0 : null);
}

/**
 * Toast plugin khai báo bằng `storefrontToast()` (PHP): layout in bảng `[data-vani-toasts]`, JS của plugin phát
 *   document.dispatchEvent(new CustomEvent('vani:toast', { detail: { id: 'vani.wishlist:added', params: { name: '…' } } }))
 * Câu lấy theo ngôn ngữ trang, `:name` thay bằng `params.name`. Mã chưa khai báo: báo ở console, không hiện gì.
 */
export function mountDeclaredToasts(toast) {
    const declared = JSON.parse(document.querySelector('script[data-vani-toasts]')?.textContent || '{}');
    document.addEventListener('vani:toast', ({ detail }) => {
        if (!Object.hasOwn(declared, detail?.id)) {
            console.warn(`vani:toast: "${detail?.id}"?`);
            return;
        }
        const { message, type, duration } = declared[detail.id];
        const params = detail.params ?? {};
        toast.show(message.replace(/:([a-z_]+)/g, (match, name) => (Object.hasOwn(params, name) ? String(params[name]) : match)), type, duration);
    });
}
