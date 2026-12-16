# vani.warehouse

Vận hành nhiều kho/cửa hàng: giao online, nhận tại quầy, nhận hàng trả, ưu tiên giữ hàng, kho do ERP/POS quản lý; chuyển kho; đối soát tồn với nguồn ngoài. Cửa hàng một kho không cần bật. Quyết định: [ADR-042](../../../docs/19-adr/ADR-042-inventory-warehouse-plugins.md).

```bash
php artisan vani:plugin:install vani.warehouse && php artisan vani:plugin:enable vani.warehouse
```

- **Admin → Kho/cửa hàng**: danh sách/tạo/sửa kho (`LocationRegistry`), quyền `warehouse.locations.manage`. **Admin → Chuyển kho**: xem phiếu cần `inventory.view`; tạo, xuất, nhận, huỷ phiếu cần `warehouse.transfer`.
- **Tồn kho**: mọi biến động đi qua `StockMovements` của Core (sổ `stock_movements`); phát `StockTransferCreated|Shipped|Received|Cancelled`. trang Chuyển kho, Kho & cửa hàng là tab dưới menu Kho (`adminMenuTab`), `StockPageLink` báo Core plugin quản lý danh sách kho; báo biến thể đã có trong phiếu chuyển (`VariantUsage`).
- **Lệnh**: `vani:warehouse:reconcile` (đối soát tồn với nguồn ngoài, `InventoryReconciliation`), `vani:warehouse:stock-card` (thẻ kho theo SKU từ sổ biến động).
- **Dữ liệu**: `plg_warehouse_transfers`, `plg_warehouse_transfer_lines`.
