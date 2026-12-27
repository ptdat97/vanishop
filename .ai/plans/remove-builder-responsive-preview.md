# Gỡ responsive preview khỏi Builder

- Ngày: 2026-12-28 · Yêu cầu: gỡ tính năng responsive_preview trong Builder cho nhẹ, đơn giản
- Trạng thái: Xong

## Phân tích

- Module sở hữu: `modules/Storefront` (Builder Admin, endpoint nhập cấu hình, bản dịch).
- Code liên quan đã đọc: `Builder.vue`, `BuilderPreview.vue`, `BuilderDrafts`, `BuilderDraftController`, `admin-workspace.php`, `BuilderWorkspaceTest`, `BuilderEngineTest`.
- Tái sử dụng: giữ Builder editor, xem trang storefront bằng link hiện có, và luồng import/export JSON.
- Hợp đồng bị đụng: route Admin nội bộ `builder.draft.preview` bị gỡ; API Storefront công khai không đổi.
- Rủi ro: import cấu hình và preview bảo trì là luồng riêng, phải giữ.

## Các bước

| # | Việc | File | Test | Trạng thái |
|---|---|---|---|---|
| 1 | Gỡ modal, iframe và endpoint render nháp; giữ endpoint import | `modules/Storefront/**` | Storefront feature + Browser | ✅ |
| 2 | Xoá bản dịch preview và cập nhật mô tả Builder | `modules/Storefront/resources/lang/**`, `docs/14-storefront/storefront.md` | Architecture | ✅ |
| 3 | Chạy test module, test Browser, Architecture, Pint và build Vue | — | — | ✅ |

## Kết quả

- Gỡ UI responsive preview, view render nháp, endpoint preview và bản dịch không còn dùng. Luồng import/export JSON, liên kết xem storefront và preview bảo trì được giữ.
- Build Vue thành công; Browser Builder: 1 test, 7 assertions; Architecture: 149 passed, 1 skipped; Pint và `git diff --check` qua.
- Toàn bộ `modules/Storefront/Tests`: 517/518 qua. Test còn lại là lỗi độc lập tại `PageBuilderTest.php:76` do truy cập `BuilderEngine::SETTING` private; file này không thuộc phần thay đổi.
