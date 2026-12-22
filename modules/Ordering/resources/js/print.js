// Phiếu giao: mở hộp in ngay khi trang tải xong; nút "In" để in lại.
document.querySelector('[data-print]')?.addEventListener('click', () => window.print());
window.addEventListener('load', () => window.print());
