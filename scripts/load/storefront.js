// Load test storefront theo ADR-052 — chỉ chạy trên staging.
//
//   k6 run -e BASE=https://staging.shop.vn scripts/load/storefront.js
//   k6 run -e BASE=... -e ORDERS_PER_MIN=500 -e PAGE_RPS=200 -e API_RPS=50 -e DURATION=10m scripts/load/storefront.js
//
// Điều kiện: IP máy chạy k6 nằm trong VANI_LOAD_TEST_IPS của staging (bỏ qua rate limit storefront — nếu không sẽ
// nhận 429 từ request thứ 21/phút của checkout); có cổng COD bật; catalog có hàng tồn đủ lớn (đơn COD giữ hàng thật).
// Sau khi chạy: kiểm tra 0 oversell (tồn không âm, đối soát tồn kho) — xem overview §7.
import http from 'k6/http';
import { check, fail } from 'k6';
import { Counter, Rate, Trend } from 'k6/metrics';

const BASE = (__ENV.BASE || '').replace(/\/$/, '');
const ORDERS_PER_MIN = Number(__ENV.ORDERS_PER_MIN || 0);
const PAGE_RPS = Number(__ENV.PAGE_RPS || 50);
const API_RPS = Number(__ENV.API_RPS || 30);
if (!/^https?:\/\/[^/?#\s]+$/.test(BASE) || !Number.isSafeInteger(ORDERS_PER_MIN) || ORDERS_PER_MIN < 0) {
    throw new Error('Cần BASE là origin HTTP(S) và ORDERS_PER_MIN là số nguyên không âm.');
}
if (![PAGE_RPS, API_RPS].every((rate) => Number.isSafeInteger(rate) && rate > 0)) {
    throw new Error('PAGE_RPS và API_RPS phải là số nguyên dương.');
}
const API = `${BASE}/api/storefront/v1`;
const DURATION = __ENV.DURATION || '5m';
const durationParts = Array.from(DURATION.matchAll(/(\d+(?:\.\d+)?)(ms|h|m|s)/g));
const secondsByUnit = { h: 3600, m: 60, s: 1, ms: 0.001 };
const durationSeconds = durationParts.reduce((total, [, amount, unit]) => total + Number(amount) * secondsByUnit[unit], 0);
if (durationParts.map(([part]) => part).join('') !== DURATION || !Number.isFinite(durationSeconds) || durationSeconds <= 0) {
    throw new Error('DURATION phải là thời lượng dương, ví dụ 10m, 30s hoặc 1h15m.');
}
const expectedOrders = Math.floor(ORDERS_PER_MIN * durationSeconds / 60);
const minimumOrders = Math.floor(expectedOrders * 0.99) + 1;
const JSON_HEADERS = { 'Content-Type': 'application/json', Accept: 'application/json' };
const ordersCreated = new Counter('orders_created');
const checkoutSucceeded = new Rate('checkout_succeeded');
const checkoutDuration = new Trend('checkout_duration', true);
const randomItem = (items) => items[Math.floor(Math.random() * items.length)];
const searchTerms = ['đầm', 'áo', 'quần', 'váy'];

export const options = {
    scenarios: {
        // Khách xem trang (HTML có page cache + gọi /_vani/phien như trình duyệt).
        browse: { executor: 'constant-arrival-rate', exec: 'browse', rate: PAGE_RPS, timeUnit: '1s', duration: DURATION, preAllocatedVUs: Math.min(500, Math.max(50, PAGE_RPS)), maxVUs: 500 },
        // Ứng dụng/headless gọi Storefront API.
        api: { executor: 'constant-arrival-rate', exec: 'api', rate: API_RPS, timeUnit: '1s', duration: DURATION, preAllocatedVUs: Math.min(300, Math.max(30, API_RPS)), maxVUs: 300 },
        // Đặt đơn COD: tạo giỏ → thêm hàng → báo giá → đặt đơn. Cấp sẵn VU cho bốn giây lượt đến để hấp thụ đợt chậm ngắn.
        ...(ORDERS_PER_MIN > 0 ? {
            checkout: { executor: 'constant-arrival-rate', exec: 'checkout', rate: ORDERS_PER_MIN, timeUnit: '1m', duration: DURATION, preAllocatedVUs: Math.min(400, Math.max(20, Math.ceil(ORDERS_PER_MIN * 4 / 60))), maxVUs: 400 },
        } : {}),
    },
    thresholds: {
        'http_req_duration{kind:page}': ['p(95)<300'],
        'http_req_duration{kind:api}': ['p(95)<200'],
        'http_req_failed': ['rate<0.01'],
        'checks': ['rate>0.99'],
        dropped_iterations: ['count==0'],
        ...(ORDERS_PER_MIN > 0 ? {
            checkout_duration: ['p(95)<1000'],
            checkout_succeeded: ['rate>0.99'],
            orders_created: [`count>=${minimumOrders}`],
        } : {}),
    },
};

export function setup() {
    const firstPage = readFixture('/products?per_page=50&page=1');
    const { total, per_page: perPage } = firstPage.meta || {};
    if (!firstPage.data?.length || ![total, perPage].every((value) => Number.isSafeInteger(value) && value > 0)) {
        fail('Catalog staging cần có sản phẩm và thông tin phân trang.');
    }
    const lastPage = Math.min(1000, Math.ceil(total / perPage));
    const numPages = Math.min(5, lastPage);
    const samplePages = Array.from({ length: numPages }, (_, index) => 1 + Math.floor(index * (lastPage - 1) / Math.max(1, numPages - 1)));
    const products = samplePages.flatMap((page) => page === 1
        ? firstPage.data
        : readFixture(`/products?per_page=50&page=${page}`).data);
    const categories = readFixture('/categories').data.map((category) => category.slug);
    const slugs = products.map((product) => product.slug);
    const variants = [];
    if (ORDERS_PER_MIN > 0) {
        const sampleSize = Math.min(20, slugs.length);
        for (let index = 0; index < sampleSize; index++) {
            const slug = slugs[Math.floor(index * slugs.length / sampleSize)];
            const detail = readFixture(`/products/${slug}`).data;
            (detail?.variants || [])
                .filter((variant) => variant.is_active && ['in_stock', 'low_stock'].includes(variant.availability))
                .forEach((variant) => variants.push(variant.id));
        }
    }
    if (ORDERS_PER_MIN > 0 && variants.length === 0) {
        fail('Cần biến thể còn hàng trong mẫu catalog khi bật checkout.');
    }

    const listingQueries = ['per_page=24', 'per_page=24&sort=price_asc', 'per_page=24&sort=price_desc'];
    for (const category of categories) {
        listingQueries.push(`per_page=24&category=${encodeURIComponent(category)}&sort=price_asc`);
    }
    const runId = Date.now().toString(36);
    if (ORDERS_PER_MIN > 0) {
        console.log(`Đối chiếu đơn theo email load-${runId}-*@example.test. Dự kiến ${expectedOrders} lượt, ngưỡng ${minimumOrders} đơn.`);
    }

    return { slugs, categories, variants, listingQueries, runId };
}

function readFixture(path) {
    const response = http.get(`${API}${path}`, { headers: JSON_HEADERS });
    if (response.status !== 200) {
        fail(`Không lấy được dữ liệu staging từ ${path} (HTTP ${response.status}).`);
    }

    return response.json();
}

export function browse(data) {
    const pages = ['/', `/san-pham/${randomItem(data.slugs)}`];
    if (data.categories.length > 0) {
        pages.push(`/danh-muc/${randomItem(data.categories)}`);
    }
    const response = http.get(`${BASE}${randomItem(pages)}`, { tags: { kind: 'page', name: 'page' } });
    check(response, { 'trang 200': (r) => r.status === 200 });
    const session = http.get(`${BASE}/_vani/phien`, { tags: { kind: 'session', name: 'session' } });
    check(session, { 'phiên 200': (r) => r.status === 200 });
}

// Các lượt đọc từ ứng dụng/headless và JS của theme theo ADR-044.
export function api(data) {
    const roll = Math.random();
    let response;
    if (roll < 0.35) {
        response = http.get(`${API}/products?${randomItem(data.listingQueries)}`, { headers: JSON_HEADERS, tags: { kind: 'api', name: 'products' } });
    } else if (roll < 0.7) {
        response = http.get(`${API}/products/${randomItem(data.slugs)}`, { headers: JSON_HEADERS, tags: { kind: 'api', name: 'product' } });
    } else if (roll < 0.85) {
        response = http.get(`${API}/search/suggestions?q=${encodeURIComponent(randomItem(searchTerms))}`, { headers: JSON_HEADERS, tags: { kind: 'api', name: 'suggestions' } });
    } else if (roll < 0.95) {
        response = http.get(`${API}/store`, { headers: JSON_HEADERS, tags: { kind: 'api', name: 'store' } });
    } else {
        response = http.get(`${API}/products?per_page=24&q=${encodeURIComponent(randomItem(searchTerms))}`, { headers: JSON_HEADERS, tags: { kind: 'api', name: 'product_search' } });
    }
    check(response, { 'api 200': (r) => r.status === 200 });
}

export function checkout(data) {
    let created = false;
    const startedAt = Date.now();
    try {
        created = placeOrder(data);
    } finally {
        checkoutDuration.add(Date.now() - startedAt);
        checkoutSucceeded.add(created);
        ordersCreated.add(created ? 1 : 0);
    }
}

function placeOrder(data) {
    const tags = { kind: 'checkout' };
    const created = http.post(`${API}/carts`, null, { headers: JSON_HEADERS, tags: { ...tags, name: 'cart' } });
    if (!check(created, { 'tạo giỏ 201': (r) => r.status === 201 })) {
        return false;
    }
    const cart = created.json('data.id');
    const headers = { ...JSON_HEADERS, 'X-Vani-Cart-Token': created.json('meta.token') };
    const line = http.post(`${API}/carts/${cart}/lines`, JSON.stringify({ variant_id: randomItem(data.variants), quantity: 1 }), { headers, tags: { ...tags, name: 'line' } });
    if (!check(line, { 'thêm hàng 200': (r) => r.status === 200 })) {
        return false;
    }
    const order = {
        contact: { full_name: 'Khách Load Test', phone: `09${String(Math.floor(Math.random() * 1e8)).padStart(8, '0')}`, email: `load-${data.runId}-${__VU}-${__ITER}@example.test` },
        shipping_address: { province_code: '29', province_name: 'Thành phố Hồ Chí Minh', ward_code: '70101065', ward_name: 'Phường Bến Thành', street_line: '12 Lê Lợi' },
        shipping_method: 'standard',
        payment_method: 'cod',
    };
    const quote = http.post(`${API}/checkout/${cart}/quote`, JSON.stringify(order), { headers, tags: { ...tags, name: 'quote' } });
    if (!check(quote, { 'báo giá 200': (r) => r.status === 200 })) {
        return false;
    }
    const placed = http.post(`${API}/checkout/${cart}/orders`, JSON.stringify({ ...order, expected_total: quote.json('data.total.amount') }), {
        headers: { ...headers, 'Idempotency-Key': `load-${data.runId}-${__VU}-${__ITER}` },
        tags: { ...tags, name: 'order' },
    });
    return check(placed, { 'đặt đơn 201 và có mã đơn': (r) => r.status === 201 && !!r.json('data.id') });
}
