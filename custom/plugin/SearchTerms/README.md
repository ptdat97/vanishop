# vani.search-terms

Thống kê từ khoá khách tìm trên cửa hàng, gồm từ khoá không ra sản phẩm, ở Admin → Sản phẩm → Từ khoá khách tìm (quyền `catalog.view`). Core nhận beacon `POST /api/storefront/v1/search/terms`, lọc trùng cùng người và cùng từ khoá trong 30 phút, bỏ từ khoá có email hay số điện thoại, đếm số sản phẩm rồi phát `Modules\Catalog\Events\ProductsSearched`; plugin cộng theo ngày.

```bash
php artisan vani:plugin:install vani.search-terms && php artisan vani:plugin:enable vani.search-terms
```

- **Dữ liệu**: `plg_search_terms_daily` (ngày, từ khoá, số lượt, số sản phẩm của lượt gần nhất). Từ khoá có dấu và không dấu gộp một dòng. Không lưu người tìm. Giữ 400 ngày (`vani:search-terms:prune`, 03:30 hằng đêm).
- **Không đếm**: khách bấm thẳng gợi ý mà không mở trang kết quả.
- **Tắt plugin**: beacon vẫn trả 204, không đếm. Từ đồng nghĩa thuộc Core nên không bị ảnh hưởng.
