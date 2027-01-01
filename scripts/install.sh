#!/usr/bin/env bash
# Cài VaniShop lên một VPS Ubuntu 24.04 trắng bằng một lệnh (docs/18-operations/production.md §4.0):
#
#   git clone https://github.com/ptdat97/vanishop.git && cd vanishop
#   sudo bash scripts/install.sh
#
# Hỏi vài câu rồi cài PHP, Nginx, MySQL, HTTPS, worker, cron và cửa hàng. Chạy lại được khi bị ngắt giữa chừng.
# Không đụng SSH và không bật tường lửa. Chạy không hỏi: xem --help.
set -Eeuo pipefail

base=/var/www/vanishop
source_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
log=/var/log/vanishop-install.log
php=8.4

domain='' name='' email='' owner=''
db_host='' db_port=3306 db_name=vanishop db_user=vanishop db_password="${VANISHOP_DB_PASSWORD:-}"
owner_password="${VANISHOP_OWNER_PASSWORD:-}"
trusted_proxies='' ssl=true build=true ask=true

usage() {
    cat <<'TXT'
Cài VaniShop lên VPS Ubuntu 24.04.

  sudo bash scripts/install.sh [tuỳ chọn]

Không có tuỳ chọn thì script hỏi từng mục.

  --domain shop.vn          Tên miền, đã trỏ về máy này
  --name "Tên cửa hàng"
  --email chu@shop.vn       Email chủ shop: đăng nhập Admin, nhận cảnh báo, chứng chỉ HTTPS
  --owner-name "Họ tên"
  --db-host HOST            Dùng MySQL có sẵn ở máy khác. Bỏ trống: cài MySQL trên máy này
  --db-port 3306  --db-name vanishop  --db-user vanishop
  --no-ssl                  Không xin chứng chỉ: HTTPS do load balancer hoặc CDN đứng trước lo
  --trusted-proxies CIDR    IP của load balancer/CDN đó, phân tách dấu phẩy
  --skip-build              Dùng public/build có sẵn thay vì build trên máy này
  --yes                     Không hỏi; thiếu mục bắt buộc thì dừng

Mật khẩu đặt qua biến môi trường (bỏ trống thì hỏi, hoặc tự sinh khi --yes):
  VANISHOP_OWNER_PASSWORD   Mật khẩu Admin, ít nhất 12 ký tự
  VANISHOP_DB_PASSWORD      Mật khẩu MySQL khi dùng --db-host
TXT
}

say() { printf '\n\033[1;34m==>\033[0m %s\n' "$*"; }
ok() { printf '    \033[32m✓\033[0m %s\n' "$*"; }
note() { printf '    \033[33m!\033[0m %s\n' "$*"; }
die() {
    printf '\n\033[31m✗ %s\033[0m\n' "$*" >&2
    exit 1
}
# Đầu ra dài vào file log; lỗi thì in phần cuối.
run() {
    if ! "$@" >>"$log" 2>&1; then
        tail -n 30 "$log" >&2
        die "Lỗi ở lệnh: $1 ${2:-}. Log đầy đủ: $log. Sửa xong chạy lại script, các bước đã xong được giữ."
    fi
}
random() { openssl rand -hex "$1"; }
prompt() { # biến, câu hỏi, mặc định
    [[ -n "${!1}" ]] && return
    if $ask; then
        read -r -p "$2${3:+ [$3]}: " "${1?}" </dev/tty
    fi
    [[ -n "${!1}" ]] || printf -v "$1" '%s' "${3:-}"
}

while (($#)); do
    case "$1" in
        --domain | --name | --email | --owner-name | --db-host | --db-port | --db-name | --db-user | --trusted-proxies)
            (($# >= 2)) || die "$1 cần giá trị."
            case "$1" in
                --owner-name) owner="$2" ;;
                *) key="${1#--}" && printf -v "${key//-/_}" '%s' "$2" ;;
            esac
            shift 2
            ;;
        --no-ssl) ssl=false && shift ;;
        --skip-build) build=false && shift ;;
        --yes) ask=false && shift ;;
        -h | --help) usage && exit 0 ;;
        *) usage >&2 && die "Không có tuỳ chọn $1." ;;
    esac
done

# ---------------------------------------------------------------- Kiểm tra máy
[[ $EUID -eq 0 ]] || die 'Cần quyền root: sudo bash scripts/install.sh'
# shellcheck disable=SC1091
. /etc/os-release
[[ "${ID:-}" == ubuntu && "${VERSION_ID:-}" == 24.04 ]] || die "Script chỉ hỗ trợ Ubuntu 24.04 (máy này: ${PRETTY_NAME:-không rõ}). Máy khác: dùng php artisan vani:setup, xem production.md §4."
[[ -f "$source_dir/artisan" && -f "$source_dir/modules/Extension/Console/InstallCommand.php" ]] || die 'Chạy script từ thư mục mã nguồn VaniShop.'
[[ "$source_dir" != "$base"* ]] || die "Clone mã nguồn ra ngoài $base (vd. /root/vanishop) rồi chạy lại."
# .installing còn lại nghĩa là lần cài trước chưa xong.
[[ ! -e "$base/current" || -e "$base/.installing" ]] || die "Cửa hàng đã được cài ở $base/current. Cập nhật bản mới: production.md §5."
if command -v ss >/dev/null && [[ -n "$(ss -Hltnp 'sport = :80' | grep -v nginx || true)" ]]; then
    die 'Cổng 80 đang do chương trình khác giữ (Apache?). Gỡ nó trước, script dùng Nginx.'
fi
: >"$log" && chmod 600 "$log"

# ---------------------------------------------------------------- Hỏi
if $ask; then
    [[ -r /dev/tty ]] || die 'Không có terminal để hỏi. Dùng --yes kèm các tuỳ chọn (--help).'
    printf '\nCài VaniShop. Trả lời vài câu, phần còn lại tự chạy (khoảng 10 phút).\n\n'
fi
prompt domain 'Tên miền, đã trỏ về máy này (vd. shop.vn)'
domain="${domain#http*://}" && domain="${domain%%/*}" && domain="${domain,,}"
[[ "$domain" =~ ^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$ ]] || die "Tên miền không hợp lệ: '$domain'."
prompt name 'Tên cửa hàng' VaniShop
prompt email 'Email chủ shop (đăng nhập Admin)'
[[ "$email" == ?*@?*.?* ]] || die "Email không hợp lệ: '$email'."
prompt owner 'Tên chủ shop' "$name"
generated_password=false
if [[ -z "$owner_password" ]] && $ask; then
    read -r -s -p 'Mật khẩu Admin, ít nhất 12 ký tự (Enter để tự sinh): ' owner_password </dev/tty && echo
fi
if [[ -z "$owner_password" ]]; then
    owner_password="$(random 10)" && generated_password=true
fi
((${#owner_password} >= 12)) || die 'Mật khẩu Admin cần ít nhất 12 ký tự.'
if [[ -z "$db_host" ]] && $ask; then
    read -r -p 'Địa chỉ MySQL có sẵn (Enter để cài MySQL trên máy này): ' db_host </dev/tty
    if [[ -n "$db_host" ]]; then
        read -r -p "Cổng [$db_port]: " answer </dev/tty && db_port="${answer:-$db_port}"
        read -r -p "Tên database [$db_name]: " answer </dev/tty && db_name="${answer:-$db_name}"
        read -r -p "Tài khoản [$db_user]: " answer </dev/tty && db_user="${answer:-$db_user}"
    fi
fi
if [[ -n "$db_host" && -z "$db_password" ]]; then
    $ask || die 'Thiếu VANISHOP_DB_PASSWORD cho --db-host.'
    read -r -s -p 'Mật khẩu MySQL: ' db_password </dev/tty && echo
fi
[[ "$db_name" =~ ^[A-Za-z0-9_]+$ && "$db_user" =~ ^[A-Za-z0-9_]+$ ]] || die 'Tên database và tài khoản chỉ gồm chữ, số, dấu gạch dưới.'
if ! $ssl && [[ -z "$trusted_proxies" ]]; then
    note 'Dùng --no-ssl mà thiếu --trusted-proxies: ứng dụng không biết khách đang dùng HTTPS, IP khách sẽ là IP của proxy.'
fi
if [[ ! -d "$source_dir/custom/plugin" ]]; then
    note 'Chưa có custom/plugin. Cửa hàng ở Việt Nam cần repo plugin để có VAT, danh mục tỉnh/phường và quy định pháp luật.'
    if $ask; then
        read -r -p '    Cài tiếp không có chúng? [y/N]: ' answer </dev/tty
        [[ "${answer,,}" == y* ]] || die "Clone repo plugin vào $source_dir/custom/plugin rồi chạy lại."
    fi
fi

# ---------------------------------------------------------------- Gói hệ thống
export DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=a
ram_mb=$(awk '/MemTotal/ {print int($2 / 1024)}' /proc/meminfo)

say 'Cài gói hệ thống (PHP, Nginx, Supervisor)'
run apt-get update
run apt-get install -y software-properties-common ca-certificates curl gnupg git unzip xz-utils acl rsync cron openssl
# Ubuntu 24.04 chưa có PHP 8.4 trong kho chính.
compgen -G '/etc/apt/sources.list.d/ondrej-ubuntu-php*' >/dev/null || run add-apt-repository -y ppa:ondrej/php
run apt-get install -y nginx supervisor "php$php"-{fpm,cli,mysql,redis,mbstring,intl,bcmath,zip,xml,curl,gd,imagick}
if $ssl; then
    run apt-get install -y certbot python3-certbot-nginx
fi
if ! command -v composer >/dev/null; then
    run curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
    expected="$(curl -fsSL https://composer.github.io/installer.sig)"
    [[ "$(sha384sum /tmp/composer-setup.php | cut -d' ' -f1)" == "$expected" ]] || die 'File cài Composer sai chữ ký.'
    run "php$php" /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
    rm -f /tmp/composer-setup.php
fi
ok "PHP $("php$php" -r 'echo PHP_VERSION;')"

if ((ram_mb < 4000)) && [[ -z "$(swapon --show)" ]]; then
    if [[ ! -f /swapfile ]] && fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile >>"$log" && swapon /swapfile 2>>"$log"; then
        echo '/swapfile none swap sw 0 0' >>/etc/fstab
        ok 'Tạo 2 GB swap'
    else
        note 'Không tạo được swap; máy ít RAM có thể thiếu bộ nhớ khi build.'
    fi
fi

# ---------------------------------------------------------------- MySQL
resuming=false
[[ ! -e "$base/.installing" ]] || resuming=true
mkdir -p "$base" && touch "$base/.installing"
db_args=()
if [[ -z "$db_host" ]]; then
    say 'Cài MySQL'
    if ! command -v mysqld >/dev/null; then
        if [[ "$(dpkg --print-architecture)" == amd64 ]]; then
            # Kho chính thức của MySQL; Ubuntu 24.04 chỉ có 8.0.
            curl -fsSL https://repo.mysql.com/RPM-GPG-KEY-mysql-2025 | gpg --dearmor --yes -o /usr/share/keyrings/mysql.gpg
            echo 'deb [signed-by=/usr/share/keyrings/mysql.gpg] https://repo.mysql.com/apt/ubuntu noble mysql-8.4-lts' >/etc/apt/sources.list.d/mysql.list
            run apt-get update
        else
            note 'Kho MySQL 8.4 không có bản cho kiến trúc này, dùng MySQL của Ubuntu.'
        fi
        run apt-get install -y mysql-server mysql-client
        printf '[mysqld]\nbind-address = 127.0.0.1\ninnodb_buffer_pool_size = %dM\n' $((ram_mb / 3)) >/etc/mysql/conf.d/vanishop.cnf
        run systemctl restart mysql
    fi
    run systemctl enable --now mysql
    mysql -e 'SELECT 1' >>"$log" 2>&1 || die 'MySQL có sẵn trên máy không cho root đăng nhập qua socket. Tạo database và tài khoản bằng tay rồi chạy lại với --db-host 127.0.0.1.'
    if ! $resuming && [[ -n "$(mysql -N -e "SELECT 1 FROM mysql.user WHERE user = '$db_user'")" ]]; then
        die "MySQL đã có tài khoản '$db_user' của ứng dụng khác. Chạy lại với --db-user và --db-name khác."
    fi
    # Chạy lại sau khi bị ngắt thì đặt mật khẩu mới; vani:setup ghi nó vào .env.
    db_password="$(random 24)"
    mysql <<SQL
CREATE DATABASE IF NOT EXISTS \`$db_name\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$db_user'@'localhost' IDENTIFIED BY '$db_password';
ALTER USER '$db_user'@'localhost' IDENTIFIED BY '$db_password';
GRANT ALL PRIVILEGES ON \`${db_name//_/\\_}\`.* TO '$db_user'@'localhost';
GRANT ALL PRIVILEGES ON \`${db_name//_/\\_}\\_drill\\_%\`.* TO '$db_user'@'localhost';
SQL
    db_args=(--db-socket=/var/run/mysqld/mysqld.sock)
    ok "$(mysqld --version | sed 's/^.*Ver/MySQL/')"
else
    command -v mysqldump >/dev/null || run apt-get install -y mysql-client
    db_args=(--db-host="$db_host" --db-port="$db_port")
fi

# ---------------------------------------------------------------- Mã nguồn
say 'Chuẩn bị mã nguồn'
id deploy >/dev/null 2>&1 || run adduser --disabled-password --gecos '' deploy
usermod -aG www-data deploy
# Bỏ release dở của lần chạy bị ngắt.
[[ ! -s "$base/.installing" ]] || rm -rf -- "$base/releases/$(basename "$(cat "$base/.installing")")"
release="$base/releases/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$release" "$base"/shared/{storage,public-cache}
basename "$release" >"$base/.installing"
rsync -a --exclude=/node_modules --exclude=/vendor --exclude=/storage --exclude='/.env' --exclude='/.env.backup*' \
    --exclude='/bootstrap/cache/*.php' --exclude=/public/storage --exclude=/public/cache --exclude=/public/plugins --exclude=/public/hot \
    "$source_dir/" "$release/"
mkdir -p "$base"/shared/storage/{app/public,framework/{cache/data,sessions,views},logs} "$release"/{bootstrap/cache,public/plugins}
ln -s ../../shared/storage "$release/storage"
ln -s ../../shared/.env "$release/.env"
ln -s ../../../shared/public-cache "$release/public/cache"
ln -s ../storage/app/public "$release/public/storage"
chown -R deploy:www-data "$base"
chmod 2775 "$base"/shared/{storage,public-cache}
find "$base/shared/storage" "$base/shared/public-cache" -type d -exec chmod 2775 {} +
# PHP-FPM, worker, cron (www-data) và người deploy đều ghi được (production.md §4.6).
setfacl -R -m u:www-data:rwX,u:deploy:rwX,d:u:www-data:rwX,d:u:deploy:rwX \
    "$base"/shared/{storage,public-cache} "$release"/{bootstrap/cache,public/plugins}
as_deploy() { run sudo -u deploy -H env PATH="$PATH" "$@"; }

cd "$release"
as_deploy composer install --no-dev --optimize-autoloader --no-interaction --no-progress
ok 'Thư viện PHP'

if $build; then
    # Node chỉ dùng để build rồi bỏ: máy chủ không cần Node để chạy.
    node_version="$(tr -d ' \n' <.nvmrc)"
    case "$(dpkg --print-architecture)" in
        amd64) node_arch=x64 ;;
        arm64) node_arch=arm64 ;;
        *) die 'Kiến trúc máy không có bản Node. Build ở máy khác rồi dùng --skip-build.' ;;
    esac
    node_file="node-v$node_version-linux-$node_arch.tar.xz"
    node_dir="$(mktemp -d)"
    trap 'rm -rf -- "$node_dir"' EXIT
    run curl -fsSL "https://nodejs.org/dist/v$node_version/$node_file" -o "$node_dir/$node_file"
    curl -fsSL "https://nodejs.org/dist/v$node_version/SHASUMS256.txt" | grep " $node_file\$" >"$node_dir/sums"
    (cd "$node_dir" && sha256sum --quiet -c sums >>"$log" 2>&1) || die 'File Node tải về sai mã kiểm.'
    run tar -xJf "$node_dir/$node_file" -C "$node_dir" --strip-components=1
    chmod 755 "$node_dir"
    PATH="$node_dir/bin:$PATH" as_deploy npm ci --no-audit --no-fund
    PATH="$node_dir/bin:$PATH" as_deploy npm run build
    rm -rf node_modules
    ok 'Giao diện'
fi
[[ -f public/build/manifest.json ]] || die 'Thiếu public/build. Bỏ --skip-build để build trên máy này.'

# ---------------------------------------------------------------- Cửa hàng
say 'Cài cửa hàng'
env_file="$base/shared/.env"
[[ -f "$env_file" ]] || install -o www-data -g www-data -m 640 .env.example "$env_file"
chown www-data:www-data "$env_file"
setup=(--domain="$domain" --name="$name" --owner-email="$email" --owner-name="$owner" --db-name="$db_name" --db-user="$db_user" "${db_args[@]}" --force --no-summary --no-interaction)
[[ -z "$trusted_proxies" ]] || setup+=(--trusted-proxies="$trusted_proxies")
VANI_SETUP_DB_PASSWORD="$db_password" VANI_SETUP_OWNER_PASSWORD="$owner_password" \
    sudo --preserve-env=VANI_SETUP_DB_PASSWORD,VANI_SETUP_OWNER_PASSWORD -u www-data \
    "php$php" artisan vani:setup "${setup[@]}" || die 'Cài cửa hàng lỗi. Sửa nguyên nhân ở trên rồi chạy lại script.'
chown deploy:www-data "$env_file" && chmod 640 "$env_file"

# ---------------------------------------------------------------- Máy chủ web, worker, cron
# Dùng lại cấu hình của image staging (docker/), chỉ đổi đường dẫn: hai nơi không lệch nhau.
say 'Cấu hình Nginx, PHP-FPM, worker, cron'
socket="/run/php/php$php-fpm.sock"
children=$((ram_mb / 2 / 80))
((children >= 8)) || children=8
((children <= 50)) || children=50

# shellcheck disable=SC2016
sed 's/\${PHP_OPCACHE_VALIDATE}/0/' docker/php.ini >"/etc/php/$php/fpm/conf.d/99-vanishop.ini"
# shellcheck disable=SC2016
sed -e "s#/run/php-fpm/www.sock#$socket#" -e 's/\${PHP_FPM_PROCESS_MANAGER}/dynamic/' -e "s/\${PHP_FPM_MAX_CHILDREN}/$children/" \
    -e '/^clear_env/d' docker/php-fpm.conf >"/etc/php/$php/fpm/pool.d/zz-vanishop.conf"

server_names="$domain"
getent ahosts "www.$domain" >/dev/null && server_names+=" www.$domain"
listen='listen 80;'
[[ ! -e /proc/net/if_inet6 ]] || listen+=' listen [::]:80;'
sed -e "s/listen 80 default_server;/$listen/" -e "s/server_name _;/server_name $server_names;/" -e "s#/var/www/html/public#$base/current/public#" \
    -e "s#unix:/run/php-fpm/www.sock#unix:$socket#" -e 's#/dev/stdout#/var/log/nginx/vanishop.access.log#' -e 's#/dev/stderr#/var/log/nginx/vanishop.error.log#' \
    docker/nginx.conf >/etc/nginx/sites-available/vanishop
ln -sfn /etc/nginx/sites-available/vanishop /etc/nginx/sites-enabled/vanishop

awk '/^\[/ { keep = ($0 == "[program:queue]" || $0 == "[program:queue-bulk]") } keep && !/^;/ && !/^std/' docker/supervisord.conf \
    | sed -e 's/^\[program:/[program:vanishop-/' -e "s#/var/www/html#$base/current#" -e 's/%(ENV_QUEUE_WORKERS)s/2/' \
        -e "s#^user=.*#&\nredirect_stderr=true\nstdout_logfile=$base/shared/storage/logs/%(program_name)s.log#" >/etc/supervisor/conf.d/vanishop.conf

cat >/etc/cron.d/vanishop <<CRON
* * * * * www-data cd $base/current && php$php artisan schedule:run >> $base/shared/storage/logs/scheduler.log 2>&1
CRON
cat >/etc/logrotate.d/vanishop <<ROTATE
$base/shared/storage/logs/scheduler.log {
    su www-data www-data
    weekly
    rotate 4
    compress
    missingok
    copytruncate
}
ROTATE
# shellcheck disable=SC2016
if grep -q '/var/www/html\|php-fpm/www.sock\|/dev/std\|\${PHP' /etc/nginx/sites-available/vanishop /etc/supervisor/conf.d/vanishop.conf "/etc/php/$php/fpm/pool.d/zz-vanishop.conf" "/etc/php/$php/fpm/conf.d/99-vanishop.ini"; then
    die 'Mẫu cấu hình trong docker/ đã đổi dạng, script chưa theo kịp. Báo lỗi này cho nhóm phát triển.'
fi
run nginx -t
run "php-fpm$php" -t

ln -sfn "releases/$(basename "$release")" "$base/current"
run systemctl enable nginx "php$php-fpm" supervisor cron
run systemctl restart "php$php-fpm" cron supervisor
run systemctl reload-or-restart nginx
if command -v ufw >/dev/null && [[ "$(ufw status)" == 'Status: active'* ]]; then
    run ufw allow 80,443/tcp
fi
ok 'Worker và cron đang chạy'

# ---------------------------------------------------------------- HTTPS
https=true
if $ssl; then
    say 'Xin chứng chỉ HTTPS'
    names=()
    for host in $server_names; do names+=(-d "$host"); done
    if certbot --nginx --non-interactive --agree-tos --redirect -m "$email" "${names[@]}" >>"$log" 2>&1; then
        ok "https://$domain"
    else
        https=false
    fi
fi

# ---------------------------------------------------------------- Kiểm tra
say 'Kiểm tra'
# Nginx nạp cấu hình không đồng bộ: thử lại vài giây.
for _ in {1..10}; do
    status="$(curl -s -o /dev/null -w '%{http_code}' --max-time 30 -H "Host: $domain" http://127.0.0.1/up || true)"
    [[ "$status" =~ ^(200|301|302)$ ]] && break
    sleep 1
done
[[ "$status" =~ ^(200|301|302)$ ]] || die "Trang chưa trả lời (HTTP $status). Xem $base/shared/storage/logs và /var/log/nginx/vanishop.error.log."
ok 'Trang đã trả lời'
sleep 3
workers="$(supervisorctl status | grep '^vanishop' || true)"
[[ -n "$workers" && -z "$(grep -v RUNNING <<<"$workers" || true)" ]] || die 'Worker không chạy. Xem: supervisorctl status.'
ok "$(wc -l <<<"$workers") worker đang chạy"
rm -f "$base/.installing"

admin_url="$(sudo -u www-data "php$php" artisan vani:admin-path --no-ansi)"
printf '\n\033[1;32mCài xong.\033[0m\n\n  Cửa hàng:   https://%s\n  Admin:      %s\n  Đăng nhập:  %s\n' "$domain" "$admin_url" "$email"
! $generated_password || printf '  Mật khẩu:   %s   (chỉ hiện lần này)\n' "$owner_password"
if ! $https; then
    printf '\n'
    note "Chưa xin được chứng chỉ HTTPS, nên CHƯA đăng nhập Admin được. Thường do tên miền chưa trỏ về máy này. Trỏ xong chạy:"
    printf '      sudo certbot --nginx --redirect -m %s --agree-tos %s\n' "$email" "${names[*]}"
fi
cat <<TXT

Việc tiếp theo:
  1. Chép $env_file về nơi an toàn. Mất file này là mất khoá giải mã và mật khẩu bản sao lưu.
  2. Admin → Cài đặt → Email gửi đi: nhập SMTP rồi bấm gửi thử. Chưa có thì đơn hàng không gửi được email.
  3. Đặt nơi sao lưu ngoài máy này, khoá SSH, tường lửa: docs/18-operations/production.md §4.1, §9.
  4. Cập nhật bản mới về sau: docs/18-operations/production.md §5.
TXT
