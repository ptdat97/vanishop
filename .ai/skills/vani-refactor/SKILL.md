---
name: vani-refactor
description: "Refactor VaniShop code without changing behavior: extract or merge services, remove duplication, move code to the right layer or module, rename, simplify, performance cleanups. Use when the user asks to refactor, clean up, deduplicate, restructure or move code between modules/layers, or when a feature needs preparatory restructuring. Enforces behavior preservation, boundary rules and contract discipline."
---

# Refactor

Mục tiêu: cấu trúc tốt hơn, **hành vi không đổi**. Đổi hành vi là việc khác — tách commit, nói rõ với người dùng.

## 1. Trước khi đụng code

- [ ] Ghi rõ hành vi phải giữ (đầu vào → đầu ra, event phát ra, dữ liệu ghi vào DB, quyền).
- [ ] Có test bao hành vi đó chưa? Chưa → viết test đặc tả hành vi hiện tại **trước**, chạy xanh trên code cũ.
- [ ] Xác định hợp đồng bị đụng (`Contracts/`, `Events/`, `hooks.php`, `#[PluginApi]`, route API, tên bảng/cột, khoá dịch, tên Inertia page). Đổi hợp đồng = không còn là refactor thuần → `.ai/workflows/contract-changes.md`; R38 cho phép đổi API plugin nhưng phải tăng `extension_api` và ghi CHANGELOG.
- [ ] Kế hoạch theo bước nhỏ, mỗi bước test xanh (`.ai/plans/TEMPLATE.md` nếu nhiều bước).

## 2. Hướng refactor đúng với repo

- Query trong controller → `Application/AdminQueries` (R9/D4).
- Logic nghiệp vụ thuần trong service/model → `Domain/` (R8).
- Hai luồng làm cùng việc → một method service, nơi khác gọi lại.
- Gọi chéo vào nội bộ module khác → qua `Contracts/` (thêm contract ở module đứng trước) hoặc Event.
- Helper trùng → `modules/Shared` chỉ khi ≥ 2 module cần và không mang nghiệp vụ thương mại (vòng 0 không tham chiếu module thương mại).
- **Không** đưa thêm tầng/khái niệm mới (Commands/Queries, Repository, API Resource, interface một implementation) — `.ai/conventions/backend.md`, `.ai/conventions/reuse.md`.
- Không đổi `docs/01-principles/coding-conventions.md` thành lý do để viết lại code đang chạy.

## 3. Thực hiện và kiểm

- Di chuyển class: sửa namespace, mọi `use`, binding trong ServiceProvider, tham chiếu trong test và docs (`grep -rn 'Tên\\Cũ' modules custom tests docs`).
- Chạy: test của module → `--testsuite=Architecture` (bắt ranh giới, snapshot) → test của module/plugin gọi vào → `pint --dirty`.
- Snapshot đổi ngoài dự kiến → bạn đã đổi hợp đồng; quay lại kiểm.
- Hiệu năng: đo trước/sau (số query bằng test hoặc `DB::listen`, `vani:bench:measure` cho storefront); ghi số đo vào báo cáo.

## 4. Báo cáo

Nêu: cái gì di chuyển/gộp, bằng chứng hành vi không đổi (test nào, chạy ra sao), hợp đồng có đổi không, docs đã sửa đường dẫn/tên chưa.
