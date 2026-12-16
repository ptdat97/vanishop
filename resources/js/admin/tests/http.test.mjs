import assert from 'node:assert/strict';
import { afterEach, test } from 'node:test';
// Chạy bằng `npm run test:admin`.
import { getJson, HttpError } from '../../../../node_modules/.cache/vani-admin/http.js';
import { setTranslator } from '../../../../node_modules/.cache/vani-admin/textTranslator.js';
import { translate } from '../../../../node_modules/.cache/vani-admin/translate.js';

setTranslator((key, params) => translate({ 'shared::admin': { toast: { connection_failed: 'Không kết nối được máy chủ.', server_error: 'Máy chủ gặp lỗi, thử lại sau.' } } }, key, params));

const realFetch = globalThis.fetch;
afterEach(() => {
    globalThis.fetch = realFetch;
});

test('mất mạng: getJson ném HttpError status 0 với thông điệp đã dịch, không lộ lỗi gốc của trình duyệt', async () => {
    globalThis.fetch = async () => {
        throw new TypeError('Failed to fetch');
    };

    await assert.rejects(getJson('/admin/x'), (error) => error instanceof HttpError && error.status === 0 && error.message === 'Không kết nối được máy chủ.');
});

test('bị huỷ: giữ AbortError để nơi gọi bỏ qua', async () => {
    globalThis.fetch = async () => {
        throw new DOMException('aborted', 'AbortError');
    };

    await assert.rejects(getJson('/admin/x'), (error) => error instanceof DOMException && error.name === 'AbortError');
});

test('lỗi máy chủ và 422: thông điệp dễ hiểu, giữ lỗi theo trường; bỏ tham số rỗng khỏi query', async () => {
    let requested = '';
    globalThis.fetch = async (url) => {
        requested = url;
        return new Response(JSON.stringify({ message: 'SQLSTATE…' }), { status: 500 });
    };
    await assert.rejects(getJson('/admin/x', { q: 'áo', page: null, status: '' }), (error) => error.status === 500 && error.message === 'Máy chủ gặp lỗi, thử lại sau.');
    assert.equal(requested, '/admin/x?q=%C3%A1o');

    globalThis.fetch = async () => new Response(JSON.stringify({ message: 'Tên bắt buộc.', errors: { name: ['Tên bắt buộc.'] } }), { status: 422 });
    await assert.rejects(getJson('/admin/x'), (error) => error.status === 422 && error.message === 'Tên bắt buộc.' && error.errors.name[0] === 'Tên bắt buộc.');
});
