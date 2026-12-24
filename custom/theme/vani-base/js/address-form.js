/**
 * Form sổ địa chỉ: đổi nước thì bật bộ ô của nước đó (tỉnh/phường, hoặc thành phố/bang/mã bưu chính) và gợi ý "Không bắt buộc" theo
 * nước. Bộ ô đang tắt nằm trong <fieldset disabled> nên không gửi lên.
 */
export function mountAddressForm() {
    const country = document.querySelector('[data-address-country]');
    const divisions = document.querySelector('[data-address-divisions]');
    const international = document.querySelector('[data-address-international]');
    if (!country || !divisions || !international) return;

    const toggle = (group, active) => {
        group.disabled = !active;
        group.hidden = !active;
    };
    const sync = () => {
        const { dataset } = country.selectedOptions[0];
        const abroad = 'international' in dataset;
        toggle(divisions, !abroad);
        toggle(international, abroad);
        [['region', 'region'], ['postal_code', 'postalCode']].forEach(([field, key]) => {
            const hint = document.getElementById(`${field}-hint`);
            if (hint) hint.hidden = key in dataset;
        });
    };
    country.addEventListener('change', sync);
    window.addEventListener('pageshow', sync);
    sync();
}
