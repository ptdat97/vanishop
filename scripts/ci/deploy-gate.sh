#!/usr/bin/env bash
# Cổng deploy (P0-4, docs/18-operations/production.md §5): chỉ deploy cặp Core + plugin đã được CI kiểm cùng nhau (ADR-063).
# Đạt khi: CI xanh trên main ở cả hai repo, và CORE_REF trong commit plugin trỏ đúng commit Core này.
#
#   scripts/ci/deploy-gate.sh                          commit của thư mục hiện tại và custom/plugin
#   scripts/ci/deploy-gate.sh <SHA Core> <SHA plugin>  khi thư mục release không có .git
#   scripts/ci/deploy-gate.sh --core-only [SHA Core]   cửa hàng không dùng plugin tuỳ chọn
#
# Repo riêng tư hoặc hết hạn mức API: đặt GITHUB_TOKEN (chỉ đọc Actions và Contents của hai repo).
set -euo pipefail

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
core_repo="${DEPLOY_GATE_REPO:-ptdat97/vanishop}"
plugin_repo="${DEPLOY_GATE_PLUGIN_REPO:-ptdat97/vanishop-plugins}"

reject() {
    echo "KHÔNG deploy: $1" >&2
    exit 1
}

core_only=false
if [[ "${1:-}" == '--core-only' ]]; then
    core_only=true
    shift
fi

auth=()
[[ -n "${GITHUB_TOKEN:-}" ]] && auth=(-H "Authorization: Bearer $GITHUB_TOKEN")

# Lỗi mạng/API → phản hồi rỗng → bên gọi từ chối.
github() {
    curl -fsS --max-time 20 -H "Accept: $1" ${auth[@]+"${auth[@]}"} "https://api.github.com/repos/$2" || true
}

ci_passed() {
    github 'application/vnd.github+json' "$1/actions/workflows/ci.yml/runs?head_sha=$2&branch=main&event=push&per_page=20" \
        | php "$here/deploy-gate.php" "$2"
}

if [[ $# -ge 1 ]]; then
    core_sha="$1"
    plugin_sha="${2:-}"
    [[ "$core_only" == true || -n "$plugin_sha" ]] || reject 'thiếu SHA của vanishop-plugins (hoặc --core-only nếu cửa hàng không dùng plugin tuỳ chọn).'
else
    core_sha="$(git -C "$root" rev-parse HEAD)"
    # storage đã thay bằng link tới shared/ (production.md §4.6); thư mục này không chứa mã nguồn.
    [[ -z "$(git -C "$root" status --porcelain --untracked-files=no -- . ':(exclude)storage')" ]] || reject "Core có thay đổi chưa commit so với $core_sha."

    if [[ "$core_only" == true ]]; then
        [[ ! -e "$root/custom/plugin" ]] || reject '--core-only nhưng có custom/plugin: bỏ tham số, hoặc bỏ thư mục đó khỏi release.'
    else
        # Không có .git riêng thì git trả commit của Core.
        [[ -e "$root/custom/plugin/.git" ]] || reject 'thiếu repo vanishop-plugins ở custom/plugin (hoặc --core-only nếu cửa hàng không dùng plugin tuỳ chọn).'
        plugin_sha="$(git -C "$root/custom/plugin" rev-parse HEAD)"
        [[ -z "$(git -C "$root/custom/plugin" status --porcelain)" ]] || reject "custom/plugin có thay đổi chưa commit so với $plugin_sha."
    fi
fi

if [[ "$core_only" == false ]]; then
    [[ "$plugin_sha" =~ ^[0-9a-f]{40}$ ]] || reject 'SHA của vanishop-plugins phải đủ 40 ký tự.'
    core_ref="$(github 'application/vnd.github.raw+json' "$plugin_repo/contents/CORE_REF?ref=$plugin_sha" | tr -d '[:space:]')"
    [[ -n "$core_ref" ]] || reject "không đọc được CORE_REF của vanishop-plugins ở $plugin_sha (chưa push, hoặc thiếu GITHUB_TOKEN)."
    [[ "$core_ref" == "$core_sha" ]] || reject "plugin $plugin_sha được kiểm với Core $core_ref, không phải $core_sha."
fi

ci_passed "$core_repo" "$core_sha"
[[ "$core_only" == true ]] || ci_passed "$plugin_repo" "$plugin_sha"

echo "Được deploy: Core $core_sha$([[ "$core_only" == true ]] || echo " + plugin $plugin_sha")"
