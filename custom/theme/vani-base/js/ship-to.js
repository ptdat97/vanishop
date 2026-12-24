const YEAR = 60 * 60 * 24 * 365;

function chosenCountry(cookie) {
    return document.cookie.split('; ').find((pair) => pair.startsWith(`${cookie}=`))?.slice(cookie.length + 1);
}

/** Ghi nước giao khách chọn; server đọc ở lần tải trang kế tiếp. */
export function rememberCountry(cookie, country) {
    const secure = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${cookie}=${country}; Path=/; Max-Age=${YEAR}; SameSite=Lax${secure}`;
}

/**
 * Ô "Giao đến": ghi nước vào cookie rồi tải lại trang để server hiện giá theo tiền tệ của thị trường đó (ADR-061 §2). Trang
 * cache dùng chung cho cả thị trường nên nước đang chọn lấy từ cookie. Khoảng giá đang lọc theo tiền tệ cũ thì bỏ.
 */
export function mountShipTo() {
    const select = document.querySelector('[data-vani-ship-to]');
    if (!select) return;
    const cookie = select.dataset.vaniShipTo;
    const sync = () => {
        const country = chosenCountry(cookie);
        if (country && [...select.options].some((option) => option.value === country)) select.value = country;
    };
    sync();
    window.addEventListener('pageshow', sync);
    const currency = select.selectedOptions[0]?.dataset.currency;
    select.addEventListener('change', () => {
        rememberCountry(cookie, select.value);
        const url = new URL(window.location.href);
        if (select.selectedOptions[0]?.dataset.currency !== currency) ['price_min', 'price_max', 'page'].forEach((name) => url.searchParams.delete(name));
        if (url.href === window.location.href) window.location.reload();
        else window.location.assign(url);
    });
}
