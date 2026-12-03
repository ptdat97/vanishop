#!/bin/sh
# Chuẩn bị thư mục ghi được rồi dựng cache (production.md §5): plugin chỉ nạp từ bootstrap/cache/vanishop-plugins.php,
# nên mỗi lần khởi động phải dựng lại từ DB. DB chưa migrate (lần đầu) thì bỏ qua — chạy lại sau vani:install.
set -e
cd /var/www/html

mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown www-data:www-data storage storage/app storage/app/public storage/framework storage/framework/cache storage/framework/cache/data \
    storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

as_app() {
    su www-data -s /bin/sh -c "$1"
}

if [ "${VANI_DOCKER_OPTIMIZE:-1}" = "1" ]; then
    as_app "php artisan optimize" || echo "vanishop: php artisan optimize lỗi (DB chưa migrate?) — chạy lại sau vani:install." >&2
else
    as_app "php artisan vani:plugin:cache" || echo "vanishop: vani:plugin:cache lỗi (DB chưa migrate?)." >&2
fi
# Link tương đối: dùng được cả trong container lẫn trên máy khi bind-mount (dev). Đã có link (kể cả link tuyệt đối của Herd)
# thì giữ nguyên.
[ -L public/storage ] || [ -e public/storage ] || as_app "php artisan storage:link --relative" || true

exec "$@"
