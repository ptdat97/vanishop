// vani.product-reviews — lọc và xem thêm đánh giá ở trang sản phẩm; gửi, sửa đánh giá ở trang từ tin mời và trong tài khoản.
(function () {
    const request = window.vani?.request ?? (() => Promise.reject(new Error('window.vani.request')));

    const mountList = (box) => {
        const form = box.querySelector('[data-reviews-filter]');
        const list = box.querySelector('[data-reviews-list]');
        const template = box.querySelector('[data-reviews-template]');
        const more = box.querySelector('[data-reviews-more]');
        const empty = box.querySelector('[data-reviews-empty]');
        const date = new Intl.DateTimeFormat(document.documentElement.lang || undefined, { day: '2-digit', month: '2-digit', year: 'numeric' });
        let page = 1;
        let running = null;

        const render = (review) => {
            const item = template.content.firstElementChild.cloneNode(true);
            const put = (name, text) => {
                const node = item.querySelector(`[data-review-${name}]`);
                node.textContent = text ?? '';
                node.hidden = !text;
            };
            item.querySelector('[data-reviews-stars]').style.setProperty('--stars', `${review.rating * 20}%`);
            put('rating', box.dataset.stars.replace('__N__', review.rating));
            put('author', review.author);
            put('date', review.published_at ? date.format(new Date(review.published_at)) : '');
            put('variant', review.variant_label ? box.dataset.bought.replace('__V__', () => review.variant_label) : '');
            put('title', review.title);
            put('body', review.body);
            const photos = item.querySelector('[data-review-photos]');
            photos.hidden = review.photos.length === 0;
            for (const photo of review.photos) {
                const link = Object.assign(document.createElement('a'), { href: photo.url, target: '_blank', rel: 'noopener' });
                link.append(Object.assign(document.createElement('img'), { src: photo.thumb_url, alt: box.dataset.photoAlt, width: 64, height: 64, loading: 'lazy', className: 'size-16 object-cover' }));
                photos.append(link);
            }
            item.querySelector('[data-review-reply]').hidden = !review.reply;
            item.querySelector('[data-review-reply-body]').textContent = review.reply?.body ?? '';
            return item;
        };
        const load = async (next) => {
            running?.abort();
            const current = (running = new AbortController());
            const query = Object.fromEntries([...new FormData(form)].filter(([, value]) => value !== ''));
            more.disabled = true;
            try {
                const { data, meta } = await request('GET', box.dataset.vaniReviews, { ...query, page: next }, { signal: current.signal });
                if (next === 1) list.replaceChildren();
                list.append(...data.map(render));
                page = meta.page;
                more.hidden = meta.page * meta.per_page >= meta.total;
                empty.textContent = meta.total === 0 ? empty.dataset.reviewsEmpty : '';
            } catch (failure) {
                if (failure.name !== 'AbortError') window.vani?.toast?.show?.(failure.message, 'error');
            } finally {
                if (running === current) more.disabled = false;
            }
        };
        form.addEventListener('change', () => load(1));
        form.addEventListener('submit', (event) => event.preventDefault());
        more.addEventListener('click', () => load(page + 1));
    };

    const mountForm = (form) => {
        const item = form.closest('[data-review-item]');
        const error = form.querySelector('[data-review-error]');
        const submit = form.querySelector('[type="submit"]');
        const stars = [...form.querySelectorAll('[data-review-stars] label')];
        const paint = () => {
            const rating = Number(new FormData(form).get('rating') ?? 0);
            stars.forEach((label, index) => {
                label.classList.toggle('text-gold', index < rating);
                label.classList.toggle('text-border', index >= rating);
            });
        };
        const fail = (message) => {
            error.textContent = message;
            error.hidden = false;
        };
        form.addEventListener('change', paint);
        paint();
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (submit.disabled) return;
            const data = new FormData(form);
            if (!data.get('rating')) return fail(form.dataset.ratingRequired);
            const files = data.getAll('photos[]').filter((file) => file.size > 0);
            data.delete('photos[]');
            files.forEach((file) => data.append('photos[]', file));
            submit.disabled = true;
            error.hidden = true;
            try {
                const { data: review } = await request('POST', form.dataset.vaniReviewForm, data);
                item.querySelector('[data-review-done]').textContent = review.status === 'published' ? form.dataset.donePublished : form.dataset.done;
                item.querySelector('[data-review-current]')?.remove();
                form.closest('details').remove();
            } catch (failure) {
                fail(Object.values(failure.errors ?? {}).flat()[0] ?? failure.message);
                submit.disabled = false;
            }
        });
    };

    document.querySelectorAll('[data-vani-reviews]').forEach(mountList);
    document.querySelectorAll('[data-vani-review-form]').forEach(mountForm);
})();
