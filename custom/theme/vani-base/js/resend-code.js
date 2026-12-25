/** Nút gửi lại mã: đếm ngược theo `data-vani-resend` (giây) rồi mở lại. Server vẫn là nơi chặn gửi quá sớm. */
export function mountResendCode() {
    document.querySelectorAll('[data-vani-resend]').forEach((button) => {
        const readyAt = Date.now() + Number(button.dataset.vaniResend) * 1000;
        const tick = () => {
            const seconds = Math.ceil((readyAt - Date.now()) / 1000);
            button.disabled = seconds > 0;
            button.textContent = seconds > 0 ? button.dataset.waitLabel.replace(':seconds', seconds) : button.dataset.label;
            if (seconds > 0) setTimeout(tick, 1000);
        };
        tick();
    });
}
