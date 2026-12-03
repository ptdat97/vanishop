#!/bin/sh
# vani:backup:drill tạo rồi xoá DB tạm `<DB>_drill_<thời điểm>_<mã>` (production.md §9). Chỉ cấp quyền trên các DB tạm đó,
# không cấp CREATE/DROP toàn cục cho user ứng dụng. Chạy một lần khi volume MySQL còn trống (docker-entrypoint-initdb.d).
set -e

if [ -z "${MYSQL_USER}" ]; then
    exit 0
fi

drill_pattern=$(printf '%s' "${MYSQL_DATABASE}_drill_%" | sed 's/_/\\_/g')

mysql --protocol=socket -uroot -p"${MYSQL_ROOT_PASSWORD}" <<SQL
GRANT ALL PRIVILEGES ON \`${drill_pattern}\`.* TO '${MYSQL_USER}'@'%';
FLUSH PRIVILEGES;
SQL
