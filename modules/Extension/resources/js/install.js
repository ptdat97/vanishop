// Trang cài đặt `/install`: gửi từng bước, mỗi bước một request, rồi hiện trang kết quả.
const $ = (id) => document.getElementById(id);
const text = JSON.parse($('text').textContent);
const form = $('form');

document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy]');
    if (!button) return;
    await navigator.clipboard?.writeText(button.previousElementSibling.textContent);
    button.textContent = text.copied;
});
const local = /^(localhost|127\.0\.0\.1)$|\.(test|localhost)$/.test(location.hostname);
$('insecure').hidden = location.protocol === 'https:' || local;

const pause = (seconds) => new Promise((resolve) => setTimeout(resolve, seconds * 1000));

// Proxy của hosting có thể cắt bước dựng database (502/504) trong khi PHP vẫn chạy: gửi lại, máy chủ trả 423 tới khi bước cũ xong.
const run = async (step, values) => {
    for (let attempt = 0; attempt < 200; attempt++) {
        let response = null;
        try {
            response = await fetch('/install', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ ...values, step }) });
        } catch { /* mất kết nối: gửi lại */ }
        if (response?.ok) return response.json();
        // Câu trả lời của bước cuối bị mất nhưng cửa hàng đã cài xong, trang cài đặt đã đóng.
        if (response?.status === 404 && step === 'finish' && attempt > 0) return { storage_linked: true };
        if (response && ![423, 502, 503, 504, 524].includes(response.status)) {
            const body = await response.json().catch(() => null);
            throw new Error(body?.message || text.noAnswer);
        }
        await pause(3);
    }
    throw new Error(text.noAnswer);
};

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const values = Object.fromEntries(new FormData(form));
    const fields = [...form.querySelectorAll('input')];
    const items = [...document.querySelectorAll('#steps li')];
    fields.forEach((field) => { field.readOnly = true; });
    items.forEach((item) => { delete item.dataset.state; });
    $('submit').disabled = true;
    $('submit').textContent = text.running;
    $('error').hidden = true;
    $('keep-open').hidden = false;
    $('progress').hidden = false;
    let result = null;
    try {
        for (const item of items) {
            item.dataset.state = 'running';
            result = await run(item.dataset.step, values);
            item.dataset.state = 'done';
        }
    } catch (error) {
        items.find((item) => item.dataset.state === 'running').dataset.state = 'failed';
        $('error').textContent = error.message;
        $('error').hidden = false;
        $('keep-open').hidden = true;
        fields.forEach((field) => { field.readOnly = false; });
        $('submit').disabled = false;
        $('submit').textContent = text.retry;
        return;
    }
    const origin = result.url || values.url;
    const admin = `${origin.replace(/\/+$/, '')}/${values.admin_path.trim().toLowerCase()}`;
    $('login').textContent = text.login.replace(':email', values.owner_email);
    $('admin-url').textContent = admin;
    $('open-admin').href = admin;
    $('open-store').href = origin;
    $('storage-link').hidden = result.storage_linked;
    $('setup').hidden = true;
    $('done').hidden = false;
    $('done').querySelector('h1').focus();
    scrollTo(0, 0);
});
