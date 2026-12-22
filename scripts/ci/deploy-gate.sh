#!/usr/bin/env bash
# Cổng deploy (P0-4, docs/18-operations/production.md §5): chỉ commit trên main có CI xanh mới được deploy.
# Dùng: scripts/ci/deploy-gate.sh [SHA]   — bỏ trống thì lấy commit của thư mục hiện tại.
# Repo riêng tư hoặc hết hạn mức API: đặt GITHUB_TOKEN (quyền đọc Actions).
set -euo pipefail

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
repo="${DEPLOY_GATE_REPO:-ptdat97/vanishop}"

if [[ $# -ge 1 ]]; then
    sha="$1"
else
    sha="$(git -C "$here" rev-parse HEAD)"
    if [[ -n "$(git -C "$here" status --porcelain --untracked-files=no)" ]]; then
        echo "KHÔNG deploy: mã nguồn có thay đổi chưa commit so với $sha." >&2
        exit 1
    fi
fi

auth=()
[[ -n "${GITHUB_TOKEN:-}" ]] && auth=(-H "Authorization: Bearer $GITHUB_TOKEN")

# Lỗi mạng/API → phản hồi rỗng → deploy-gate.php từ chối.
response="$(curl -fsS --max-time 20 -H 'Accept: application/vnd.github+json' ${auth[@]+"${auth[@]}"} \
    "https://api.github.com/repos/$repo/actions/workflows/ci.yml/runs?head_sha=$sha&branch=main&event=push&per_page=20" || true)"

printf '%s' "$response" | php "$here/deploy-gate.php" "$sha"
