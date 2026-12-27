---
paths:
  - 'modules/*/Persistence/**'
  - 'custom/plugin-base/*/Database/**'
  - 'custom/plugin/*/Database/**'
  - 'custom/plugin-base/*/Persistence/**'
  - 'custom/plugin/*/Persistence/**'
---

# Database and models

## Sở hữu bảng
Chỉ module/plugin sở hữu bảng được truy vấn bảng đó (R11). Bảng mới của module ghi vào `modules/<M>/README.md` (D5). Plugin dùng tiền tố `plg_<plugin>_`. Không sửa migration đã chạy — tạo migration mới.

## Migration
Phải `down()` chạy được (CI migrate rollback). Chạy trên cả SQLite và MySQL 8.4. Sau khi đổi schema: `php artisan vani:docs:schema` để sinh lại `docs/07-database/schema.generated.md` (CI `--check`). Xem cấu trúc bảng bằng tool Boost `database-schema`.

## Model
`$fillable` tường minh, cast enum và tiền; không đặt logic nghiệp vụ phức tạp trong model. Tránh N+1 (lazy loading bị chặn ở local/test). Bảng sổ (movement, payment event, audit) chỉ insert.
