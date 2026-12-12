/**
 * <x-theme::quantity>: nút [data-quantity-step] đổi giá trị ô mà nó trỏ tới (aria-controls), trong khoảng min–max.
 * Trang giỏ dùng [data-cart-step] (cart.js) vì mỗi lần đổi phải gửi lên máy chủ.
 */
export function mountQuantitySteppers() {
    const range = (input) => [Math.max(1, Number(input.min) || 1), input.max === '' ? Infinity : Number(input.max)];
    const sync = (input) => {
        const [min, max] = range(input);
        input.closest('.vani-quantity').querySelectorAll('[data-quantity-step]').forEach((button) => {
            const value = input.valueAsNumber;
            const ended = Number(button.dataset.quantityStep) < 0 ? value <= min : value >= max;
            button.toggleAttribute('aria-disabled', ended);
            if (ended) button.setAttribute('aria-disabled', 'true');
            else button.removeAttribute('aria-disabled');
        });
    };

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-quantity-step]');
        if (!button || button.getAttribute('aria-disabled') === 'true') return;
        const input = document.getElementById(button.getAttribute('aria-controls'));
        const [min, max] = range(input);
        const value = Number.isNaN(input.valueAsNumber) ? min - Number(button.dataset.quantityStep) : input.valueAsNumber;
        input.value = String(Math.min(max, Math.max(min, value + Number(button.dataset.quantityStep))));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });
    document.addEventListener('input', (event) => {
        if (event.target.matches('.vani-quantity:has([data-quantity-step]) input')) sync(event.target);
    });
    document.addEventListener('change', (event) => {
        if (event.target.matches('.vani-quantity:has([data-quantity-step]) input')) sync(event.target);
    });
    // Trình duyệt khôi phục giá trị đã nhập khi quay lại / tải lại trang.
    window.addEventListener('pageshow', () => document.querySelectorAll('.vani-quantity:has([data-quantity-step]) input').forEach(sync));
}
