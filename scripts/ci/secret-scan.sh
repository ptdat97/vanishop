#!/usr/bin/env bash
# Quét khoá lộ trong toàn bộ lịch sử git của commit hiện tại (R21, docs/15-security/security.md §9).
# Dùng: scripts/ci/secret-scan.sh   — máy dev: đặt GITLEAKS_BIN hoặc có sẵn gitleaks trong PATH.
# Linux x64 (CI): tự tải đúng bản đã ghim và đối chiếu checksum.
# Giá trị tìm thấy luôn bị che: log CI của repo công khai ai cũng đọc được.
set -euo pipefail

version='8.30.1'
sha256='551f6fc83ea457d62a0d98237cbad105af8d557003051f41f3e7ca7b3f2470eb'

# SECRET_SCAN_ROOT: quét repo khác, vd. vanishop-plugins ở custom/plugin (có .gitleaks.toml riêng).
root="${SECRET_SCAN_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)}"

# Clone nông chỉ thấy commit cuối: quét vẫn "đạt" nhưng bỏ sót lịch sử.
if [[ "$(git -C "$root" rev-parse --is-shallow-repository)" != 'false' ]]; then
    echo '::error::Clone nông, không quét được lịch sử. Checkout với fetch-depth: 0.' >&2
    exit 2
fi

bin="${GITLEAKS_BIN:-$(command -v gitleaks || true)}"

if [[ -z "$bin" ]]; then
    if [[ "$(uname -sm)" != 'Linux x86_64' ]]; then
        echo "Chưa có gitleaks. Cài bản $version rồi đặt GITLEAKS_BIN." >&2
        exit 2
    fi
    dir="$(mktemp -d)"
    curl -fsSL --retry 3 --max-time 120 -o "$dir/gitleaks.tar.gz" \
        "https://github.com/gitleaks/gitleaks/releases/download/v$version/gitleaks_${version}_linux_x64.tar.gz"
    echo "$sha256  $dir/gitleaks.tar.gz" | sha256sum --check --quiet
    tar -xzf "$dir/gitleaks.tar.gz" -C "$dir" gitleaks
    bin="$dir/gitleaks"
fi

# Quét HEAD chứ không phải mọi nhánh: kết quả của một SHA không đổi theo nhánh khác (cổng deploy dựa vào nó).
# --verbose in tệp, dòng, commit của từng phát hiện; --redact=100 che giá trị; grep bỏ tên, email tác giả.
if ! "$bin" git --config "$root/.gitleaks.toml" --redact=100 --verbose --no-banner --no-color --log-opts='HEAD' "$root" 2>&1 \
    | grep -vE '^(Author|Email|Date|Entropy|Secret|Link): '; then
    echo '::error::Có thể lộ khoá. Khoá thật: thu hồi và cấp lại TRƯỚC, xoá khỏi code không đủ. Giá trị giả: thêm đúng giá trị đó vào .gitleaks.toml.' >&2
    exit 1
fi

echo 'Secret scan: OK'
