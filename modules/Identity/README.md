# Identity

> Vòng 0 · Mức domain: **Rich (RBAC)** · Tài liệu: [security.md](../../docs/15-security/security.md)

## Trách nhiệm

Nhân viên, vai trò theo phạm vi (Owner/location), đăng nhập Admin, nhật ký audit và màn xem; danh mục quyền, phạm vi và menu Admin (contract).

## Bất biến

- Mọi thao tác Admin kiểm quyền qua `Authorizer`/Gate theo phạm vi.
- `audit_logs` là sổ ([BB23](../../docs/07-database/database.md#2-danh-mục-bất-biến), R31). Dòng cũ hơn `identity.audit_archive_months` (mặc định 24) được chuyển **nguyên vẹn** (giữ id) sang `audit_logs_archive` bởi `vani:audit:archive` — không mất truy vết.
- Nhân viên không tự khoá/đổi vai trò của mình; chỉ Owner cấp quyền `*`.
- Đăng nhập bằng mã chỉ cho vai trò được bật; tài khoản có quyền `*` hoặc `staff.manage` luôn dùng mật khẩu ([ADR-020](../../docs/19-adr/ADR-020-admin-path-no-2fa.md), `StaffPhoneLoginTest`).

## Bảng sở hữu

- `staff_users`
- `roles`
- `role_permissions`
- `staff_role_assignments`
- `staff_saved_filters`
- `audit_logs`
- `audit_logs_archive`

## Contract công bố

| Contract | Loại | Ghi chú |
|---|---|---|
| `AdminNavigation` | interface | giữa module |
| `AuditLogger` | interface | plugin |
| `AuditSubjects` | interface | giữa module — mã và link của đối tượng ở màn Nhật ký thao tác (`Data\AuditSubject`) |
| `Authorizer` | interface | giữa module |
| `PermissionRegistry` | interface | giữa module |
| `StaffDirectory` | interface | giữa module |
| `StaffNames` | interface | giữa module |
| `CurrentStaff` | interface | plugin — id nhân viên đang thao tác ở Admin (0.5.244) |
| `StaffRejected` | class | giữa module |

---

Bảng sở hữu và contract lấy từ code (migration `Schema::create`, `Contracts/`, `#[PluginApi]`); arch test D5 kiểm README liệt kê đủ bảng sở hữu. "plugin" = API cho plugin (ADR-048); "giữa module" = chỉ module khác của Core dùng.
