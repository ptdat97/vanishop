/**
 * Chép chữ vào bộ nhớ tạm; trả `false` khi trình duyệt không cho. `navigator.clipboard` chỉ có ở HTTPS hoặc localhost, nên
 * trang mở qua HTTP (máy trong mạng cửa hàng) dùng cách cũ.
 */
export async function copyText(text: string): Promise<boolean> {
    if (navigator.clipboard) {
        try {
            await navigator.clipboard.writeText(text);
            return true;
        } catch {
            // Bị từ chối quyền: thử cách cũ.
        }
    }

    const area = document.createElement('textarea');
    area.value = text;
    area.readOnly = true;
    area.style.position = 'fixed';
    area.style.opacity = '0';
    const focused = document.activeElement;
    document.body.append(area);
    area.select();
    try {
        return document.execCommand('copy');
    } catch {
        return false;
    } finally {
        area.remove();
        if (focused instanceof HTMLElement) focused.focus();
    }
}
