---
paths:
  - 'tests/**'
  - 'modules/*/Tests/**'
  - 'custom/plugin-base/*/Tests/**'
  - 'custom/plugin/*/Tests/**'
---

# Tests

## Vị trí
Test của module ở `modules/<M>/Tests/{Feature,Unit}`, plugin ở `<thư mục plugin>/<P>/Tests/{Feature,Unit,Browser,Concurrency}`, test cần nhiều plugin tuỳ chọn cùng lúc ở `custom/plugin/tests`, kiến trúc ở `tests/Architecture`, concurrency (MySQL) ở `tests/Concurrency`, trình duyệt ở `tests/Browser`. Đọc test cùng thư mục và theo cách viết đó (Pest, tên test tiếng Việt mô tả hành vi). Skill `testing-best-practices`.

`vendor/bin/pest` chỉ chạy Core và plugin hệ thống; plugin tuỳ chọn chạy bằng `custom/plugin/pest`. Test của Core không đọc mã hay test trong `custom/plugin`; địa chỉ, thuế, số điện thoại của Việt Nam trong test Core lấy từ `tests/Support/SampleMarket` (ADR-064).

## Snapshot và baseline
Không cập nhật `*.snapshot` hay `translation-baseline.php` để làm test xanh; chỉ sau khi chủ ý đổi hợp đồng (`.ai/workflows/contract-changes.md`). Baseline dịch chỉ được giảm.

## Đỏ sẵn
Một số arch test đỏ trên Windows do dấu phân cách đường dẫn. Trước khi kết luận mình làm hỏng: `git stash`, chạy lại trên HEAD sạch, so sánh.

## Không xoá test
Không xoá hoặc nới test khi chưa được duyệt. Lỗi concurrency/nhất quán đã gặp → regression test (R33).
