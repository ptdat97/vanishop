#!/usr/bin/env bash
# Đóng gói VaniShop thành một file zip tải lên cPanel/hosting không có Composer và npm
# (docs/18-operations/production.md §4.0):
#
#   bash scripts/package.sh
#
# Lấy mã nguồn từ commit hiện tại, không từ thư mục làm việc: .env, ảnh, log và file chưa commit không lọt vào gói.
set -Eeuo pipefail
umask 022

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
plugins=true output=''

usage() {
    cat <<'TXT'
Đóng gói VaniShop thành file zip để tải lên cPanel.

  bash scripts/package.sh [tuỳ chọn]

  --output duong-dan.zip    Nơi lưu (mặc định: vanishop-<ngày>-<commit>.zip ở thư mục mã nguồn)
  --no-plugins              Không kèm custom/plugin

Cần git, PHP 8.4, Composer, Node/npm và zip trên máy đóng gói. Máy chủ chỉ cần PHP và MySQL.
TXT
}

die() { printf '✗ %s\n' "$1" >&2; exit 1; }
say() { printf '→ %s\n' "$1"; }
warn() { printf '! %s\n' "$1" >&2; }

while (($#)); do
    case "$1" in
        --output) [[ -n "${2:-}" ]] || die 'Thiếu đường dẫn sau --output.'; output="$2"; shift 2 ;;
        --no-plugins) plugins=false; shift ;;
        -h | --help) usage; exit 0 ;;
        *) usage >&2; die "Không hiểu tuỳ chọn: $1" ;;
    esac
done

for tool in git php composer npm zip tar; do
    command -v "$tool" >/dev/null || die "Máy này thiếu $tool."
done

# Thư mục con không phải repo thì git trả lời thay bằng repo cha: so đúng thư mục gốc.
is_repo() { [[ -d "$1" && "$(git -C "$1" rev-parse --show-toplevel 2>/dev/null)" == "$(cd "$1" && pwd -P)" ]]; }
export_head() {
    [[ -z "$(git -C "$1" status --porcelain)" ]] || warn "$2 có thay đổi chưa commit, gói không gồm các thay đổi đó."
    git -C "$1" archive --format=tar HEAD | tar -xf - -C "$3"
}

is_repo "$root" || die "$root không phải repo git. Lấy mã nguồn bằng git clone rồi chạy lại."
commit="$(git -C "$root" rev-parse --short HEAD)"
output="${output:-$root/vanishop-$(date +%Y%m%d)-$commit.zip}"
mkdir -p "$(dirname "$output")"
output="$(cd "$(dirname "$output")" && pwd)/$(basename "$output")"
[[ ! -e "$output" ]] || die "Đã có $output. Xoá file cũ hoặc đặt tên khác bằng --output."

work="$(mktemp -d)"
trap 'rm -rf -- "${work:?}"' EXIT
app="$work/vanishop"
mkdir "$app"

say "Lấy mã nguồn ở commit $commit"
export_head "$root" 'Mã nguồn' "$app"
if $plugins && is_repo "$root/custom/plugin"; then
    mkdir -p "$app/custom/plugin"
    export_head "$root/custom/plugin" 'custom/plugin' "$app/custom/plugin"
elif $plugins && [[ -d "$root/custom/plugin" ]]; then
    die 'custom/plugin không phải repo git. Clone lại repo plugin, hoặc dùng --no-plugins.'
else
    warn 'Gói không có plugin tuỳ chọn. Cửa hàng ở Việt Nam cần chúng để có VAT và danh mục tỉnh/phường.'
fi

cd "$app"
# Chỉ dùng khi phát triển. Bỏ trước khi Composer dựng bản đồ class.
rm -rf -- .ai .claude .github .mcp.json .gitleaks.toml .ignore AGENTS.md CLAUDE.md README.md boost.json compose.yaml compose.dev.yaml \
    docker docs scripts tests phpstan.neon phpunit.xml rector.php custom/plugin/tests
find modules custom -type d -name Tests -prune -exec rm -rf -- {} +

say 'Cài thư viện PHP'
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
say 'Build giao diện'
npm ci --no-audit --no-fund --loglevel=error >/dev/null
npm run build >"$work/build.log" 2>&1 || { cat "$work/build.log" >&2; die 'Build giao diện lỗi.'; }
[[ -f public/build/manifest.json && -f vendor/autoload.php ]] || die 'Gói thiếu vendor hoặc public/build.'
rm -rf -- node_modules
# Cache sinh ra lúc đóng gói; máy chủ tự dựng lại.
rm -f -- bootstrap/cache/*.php storage/logs/*.log storage/framework/views/*.php
mkdir -p storage/app/public storage/framework/{cache/data,sessions,views} storage/logs
[[ ! -e .env ]] || die 'Gói có file .env, dừng lại.'

cat >HUONG-DAN-CAI-DAT.txt <<'TXT'
CÀI VANISHOP LÊN CPANEL

1. cPanel → MySQL Databases: tạo một database trống, một tài khoản, cấp cho tài khoản toàn quyền (ALL PRIVILEGES).
   Cần MySQL 8, không dùng được MariaDB.
2. cPanel → Select PHP Version hoặc MultiPHP Manager: chọn PHP 8.4 cho tên miền, bật các extension
   pdo_mysql, mbstring, intl, bcmath, zip, curl, dom, gd, fileinfo, openssl.
3. cPanel → File Manager: tải file zip lên thư mục home (ngang hàng với public_html, không để trong public_html),
   rồi bấm Extract. Mã nguồn nằm ở thư mục vanishop.
4. cPanel → Domains: đổi Document Root của tên miền thành vanishop/public. Nếu cPanel không cho đổi, nhờ nhà cung cấp.
5. Bật SSL cho tên miền, rồi mở https://ten-mien-cua-ban. Trang cài đặt tự hiện ra, điền form và bấm Cài đặt.
   Làm ngay sau bước 4: khi chưa cài, ai mở trang trước cũng cài được.
6. Thêm ba lệnh cron mà trang cuối in ra (cPanel → Cron Jobs, chạy mỗi phút).
7. Tải file vanishop/.env về cất ở nơi an toàn, xoá file zip trên hosting.

ĐÃ CÓ CỬA HÀNG ĐANG CHẠY: không giải nén gói này đè lên thư mục vanishop.
Làm theo docs/18-operations/production.md §5.3 trong mã nguồn.
TXT

say 'Nén'
chmod -R u=rwX,go=rX .
(cd "$work" && zip -qrX vanishop.zip vanishop)
mv "$work/vanishop.zip" "$output"

printf '✓ %s (%s)\n' "$output" "$(du -h "$output" | cut -f1 | tr -d ' ')"
printf '  Tải lên hosting rồi làm theo vanishop/HUONG-DAN-CAI-DAT.txt trong gói.\n'
