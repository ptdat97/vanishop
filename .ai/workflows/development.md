# Quy trình làm việc: phân tích → kế hoạch → triển khai → kiểm thử → báo cáo

Áp dụng cho mọi thay đổi code. Việc nhỏ (sửa chữ, một dòng) được gộp bước 1–2 trong đầu, nhưng không bỏ bước 4–5.

## 1. Phân tích

- [ ] Đọc `.ai/rules/index.md`, mọi rule có glob khớp đường dẫn sẽ sửa; `grep -rin '<từ khoá>' .ai/rules`.
- [ ] Xác định module/plugin sở hữu ([boundaries](../architecture/boundaries.md)), tài liệu gốc trong `docs/` của tính năng ([context/project](../context/project.md#nguồn-sự-thật--tra-ở-đâu)).
- [ ] Đọc code hiện có: controller/route, service Application, Contracts liên quan, test cùng thư mục. Tìm thứ tái dùng được ([reuse](../conventions/reuse.md)).
- [ ] Xác định bề mặt hợp đồng bị đụng: `Contracts/`, `Events/`, `hooks.php`, `#[PluginApi]`, route `storefront-api`/`integration-api`, schema event, migration, bản dịch. Có → đọc [contract-changes](contract-changes.md).
- [ ] Khi tài liệu và code mâu thuẫn: tin code, ghi lại để sửa docs.

Dừng và hỏi khi: cần đổi ranh giới module, thêm extension point, thêm dependency, đổi hành vi tiền/tồn/trạng thái đơn mà yêu cầu không nói rõ, hoặc việc thuộc phạm vi ADR-033.

## 2. Lập kế hoạch

- Việc > 1 bước hoặc > 1 module: viết kế hoạch theo [plans/TEMPLATE.md](../plans/TEMPLATE.md) (lưu vào `.ai/plans/` nếu kéo dài nhiều phiên).
- Kế hoạch nêu: file sẽ sửa, hợp đồng bị đổi, test sẽ thêm, docs sẽ cập nhật, rủi ro (tiền, tồn, concurrency, quyền).
- Chọn thay đổi nhỏ nhất đạt yêu cầu. Thiếu extension point → đề xuất theo [plugin-system §10a](../../docs/05-plugin/plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core), chờ duyệt.

## 3. Triển khai

- Theo pattern file cùng loại trong module ([conventions/backend](../conventions/backend.md), [frontend](../conventions/frontend.md)).
- Một commit một mục đích. Core trước, plugin sau (R38). Không trộn refactor với đổi hành vi.
- Không đổi business logic ngoài phạm vi yêu cầu; thấy lỗi khác thì ghi lại để báo, không sửa lén.
- Chữ hiển thị: khoá dịch đủ `vi` + `en`.
- Hành vi đổi → cập nhật tài liệu gốc trong `docs/` cùng commit (không tạo tài liệu mới nếu đã có tài liệu gốc).

## 4. Kiểm thử

Thứ tự từ hẹp đến rộng ([context/commands](../context/commands.md)):

1. Test mới/sửa của tính năng (feature test trước; unit chỉ cho logic không dùng framework). Bao: thành công, validation, quyền (403), nhánh bỏ qua/lỗi, idempotency nếu có.
2. Test của module bị đụng: `php artisan test --compact modules/<M>/Tests`.
3. `--testsuite=Architecture` khi đụng ranh giới, hợp đồng, bản dịch, Admin UI, plugin.
4. Plugin bị đụng: `custom/{plugin,plugin-base}/<P>/Tests`; `custom/plugin` là repo riêng (`vanishop-plugins`), chạy test bằng `custom/plugin/pest`, commit ở đó. Core và `tests/` phải xanh khi không có `custom/plugin` (CI của Core chạy như vậy).
5. `vendor/bin/pint --dirty --format agent`; `npm run build` nếu đổi Vue/TS.
6. Lỗi concurrency/nhất quán đã gặp → regression test (R33).

Test đỏ: xác định do mình hay đỏ sẵn (`git stash` → chạy lại trên HEAD sạch). Không sửa test cho xanh khi hành vi đúng là hành vi cũ; không xoá test khi chưa được duyệt.

## 5. Báo cáo

Báo cho người dùng (ngắn, theo thứ tự):

- **Đã làm**: hành vi thay đổi gì, cho ai (1–3 câu, không liệt kê từng file).
- **Kiểm thử**: lệnh đã chạy và kết quả thật; test đỏ sẵn nêu rõ là đỏ sẵn.
- **Hợp đồng / docs**: snapshot, `extension_api`, version plugin, CHANGELOG, tài liệu đã cập nhật.
- **Chưa làm / rủi ro / phát hiện ngoài phạm vi**: việc còn lại, quyết định cần người dùng.
- Commit: Conventional Commits (`feat(fulfillment): …`), thân giải thích *vì sao*. Chỉ commit/push khi người dùng yêu cầu.
