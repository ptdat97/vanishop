/**
 * Form sổ địa chỉ: đổi nước thì bật nhóm ô của nước đó (chọn từ danh mục địa giới, hoặc nhập tay; ô mã bưu chính) và gợi ý "Không bắt
 * buộc" theo nước. Nhóm đang tắt nằm trong <fieldset disabled> nên không gửi lên. Trang chỉ in danh mục của một nước: chọn nước có danh
 * mục khác thì tải lại form theo nước đó.
 */
export function mountAddressForm() {
    const country = document.querySelector('[data-address-country]');
    if (!country) return;
    const divisions = document.querySelector('[data-address-divisions]');
    const free = document.querySelector('[data-address-free]');
    const postalCode = document.querySelector('[data-address-postal-code]');

    const toggle = (group, active) => {
        if (!group) return;
        group.disabled = !active;
        group.hidden = !active;
    };
    const sync = () => {
        const { dataset } = country.selectedOptions[0];
        const directory = 'directory' in dataset;
        if (directory && divisions?.dataset.addressDivisions !== country.value) {
            window.location.search = new URLSearchParams({ country_code: country.value });
            return;
        }
        toggle(divisions, directory);
        toggle(free, !directory);
        toggle(postalCode, 'postalCode' in dataset);
        [['region', 'regionRequired'], ['postal_code', 'postalCodeRequired']].forEach(([field, key]) => {
            const hint = document.getElementById(`${field}-hint`);
            if (hint) hint.hidden = key in dataset;
        });
    };
    country.addEventListener('change', sync);
    window.addEventListener('pageshow', sync);
    sync();
}
