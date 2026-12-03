# .ai — hướng dẫn cho AI agent

Bộ hướng dẫn để AI agent (Claude Code, Codex, Cursor…) làm việc trên VaniShop **theo code thật**. Nội dung ở đây là *cách làm việc* và *bản đồ dẫn tới docs/*; kiến thức nghiệp vụ và quyết định kiến trúc nằm ở [docs/](../docs/README.md) — không chép lại.

| Thư mục | Dùng khi | Ai nạp |
|---|---|---|
| [rules/](rules/index.md) | Trước khi sửa file: luật bắt buộc theo đường dẫn (glob) | `CLAUDE.md`/`AGENTS.md` yêu cầu đọc `rules/index.md`; `rules/boost/` do Laravel Boost sinh |
| [context/](context/project.md) | Bắt đầu phiên: dự án là gì, nguồn sự thật ở đâu, lệnh hay dùng | Đọc theo nhu cầu |
| [architecture/](architecture/boundaries.md) | Đặt code vào đâu, được phụ thuộc vào đâu, test nào chặn | Đọc theo nhu cầu |
| [conventions/](conventions/backend.md) | Viết code giống code hiện có (đo từ repo, không phải lý tưởng) | Đọc theo nhu cầu |
| [workflows/](workflows/development.md) | Quy trình phân tích → kế hoạch → triển khai → kiểm thử → báo cáo; đổi hợp đồng | Bắt buộc cho mọi thay đổi code |
| [skills/](skills/) | Việc theo loại: module, plugin, API, refactor, review | Boost đồng bộ sang `.claude/skills/` (`php artisan boost:update`) |
| [plans/](plans/README.md) | Lưu kế hoạch cho việc nhiều bước / nhiều phiên | Agent tạo khi cần |
| [examples/](examples/README.md) | Code mẫu thật trong repo để bắt chước | Đọc theo nhu cầu |

## Thứ tự ưu tiên khi mâu thuẫn

1. Arch test và CI (`tests/Architecture`, `.github/workflows/ci.yml`) — luật thi hành được.
2. ADR đang hiệu lực ([docs/19-adr](../docs/19-adr/README.md)) và [architecture-rules](../docs/01-principles/architecture-rules.md).
3. Code hiện có (pattern lặp lại nhiều nơi là convention).
4. `.ai/` (tài liệu này) — nếu sai lệch so với 1–3 thì sửa `.ai/`, không sửa code cho khớp.

## Bảo trì

- Sửa luật theo đường dẫn: sửa file trong `rules/` rồi chạy lại index:
  `php artisan tinker --execute 'app(\Laravel\Boost\Rules\RuleRepository::class)->writeIndex();'`
- Không sửa `rules/boost/` và khối `<laravel-boost-guidelines>` trong `CLAUDE.md` — Boost ghi đè khi `boost:update`.
- `AGENTS.md` phải giống hệt `CLAUDE.md` (`tests/Architecture/AgentGuidelinesTest.php`). Sửa `CLAUDE.md` hoặc chạy `boost:update` xong thì `cp CLAUDE.md AGENTS.md`.
- Sửa skill ở `.ai/skills/<tên>/SKILL.md`, rồi `php artisan boost:update` (hoặc chép sang `.claude/skills/<tên>/`) để hai nơi giống nhau.
- Số liệu (số module, plugin, route) không ghi ở đây — xem [module-features](../docs/00-overview/module-features.md), [system-map §6](../docs/02-architecture/system-map.md).
