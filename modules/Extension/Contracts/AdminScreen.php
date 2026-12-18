<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts;

use Closure;
use Modules\Extension\Contracts\Data\Metric;
use Modules\Extension\Contracts\Data\Series;

/**
 * Service contract: màn hình Admin của Core lấy phần mở rộng do plugin khai báo (ADR-030) và phần trang danh sách do
 * module Core khác góp (`moduleColumn/moduleActions/moduleTools`, 0.5.149 — một registry cho mọi phần của danh sách).
 * Tài nguyên do module sở hữu màn hình khai báo (`declareResource`, 0.3.39) — Extension (vòng 0) không biết tên tài
 * nguyên thương mại nào (R29). Id truyền cho plugin là id nội bộ (int) của bản ghi Core. Chỉ trả phần của plugin đang bật;
 * phần của module Core luôn có.
 */
interface AdminScreen
{
    /**
     * Module sở hữu màn hình Admin khai báo tài nguyên mở rộng được (gọi trong `register()` của ServiceProvider, trước khi
     * plugin boot). Plugin đăng ký phần mở rộng cho tài nguyên chưa khai báo → InvalidArgumentException.
     */
    public function declareResource(string $resource): void;

    /**
     * Tài nguyên đã khai báo, theo thứ tự khai báo.
     *
     * @return list<string>
     */
    public function resources(): array;

    /**
     * Phần form của plugin + giá trị hiện tại (null khi tạo mới).
     *
     * Khoá input trong form: `extensions.<input>.<key>.<field>` (`input` = id plugin dạng slug, vd. `vani-wishlist`).
     *
     * @return list<array{plugin: string, input: string, key: string, label: string, fields: list<array<string, mixed>>, values: array<string, mixed>}>
     */
    public function formSections(string $resource, ?int $id): array;

    /**
     * Rule validate cho input `extensions.<input>.<section>.<field>` — Core validate trước khi lưu.
     *
     * @return array<string, list<mixed>>
     */
    public function validationRules(string $resource): array;

    /**
     * Lưu bản ghi Core rồi các phần form của plugin trong **cùng transaction** (lỗi ở plugin → rollback cả hai).
     *
     * @template T
     *
     * @param  array<string, mixed>  $input  giá trị `extensions` của request
     * @param  Closure(): T  $save  thao tác lưu của Core
     * @param  Closure(T): int  $idOf  lấy id bản ghi từ kết quả lưu
     * @return T
     */
    public function saving(string $resource, array $input, Closure $save, Closure $idOf): mixed;

    /**
     * Cột của module Core trên trang danh sách (0.5.149, thay slot `vani.admin.<tài nguyên>.list_columns`): luôn hiện,
     * trước cột của plugin. `resolve` tự kiểm quyền, trả null khi không áp dụng; `edit_values`/`urls` (tuỳ chọn) cho ô sửa
     * nhanh và liên kết theo dòng.
     *
     * @param  Closure(list<int>): (array{key: string, label: string, values: array<int, scalar|null>, edit_values?: array<int, mixed>, urls?: array<int, string>}|null)  $resolve
     */
    public function moduleColumn(string $resource, string $module, Closure $resolve, int $order = 100): void;

    /**
     * Thao tác hàng loạt của module Core (thay slot `vani.admin.<tài nguyên>.bulk_actions`): module có route riêng, tự kiểm
     * quyền. Thao tác: `key, label, url, confirm` + tuỳ chọn `method, target, fields, data, preview_url`.
     *
     * @param  Closure(): list<array<string, mixed>>  $actions
     */
    public function moduleActions(string $resource, string $module, Closure $actions, int $order = 100): void;

    /**
     * Công cụ tải file của module Core ở đầu danh sách (thay slot `vani.admin.<tài nguyên>.list_tools`), cùng hình dạng
     * với `tools()`; module có route riêng, tự kiểm quyền.
     *
     * @param  Closure(): list<array<string, mixed>>  $tools
     */
    public function moduleTools(string $resource, string $module, Closure $tools, int $order = 100): void;

    /**
     * Thẻ số liệu của module Core trên trang chi tiết (2026-12-18, vd. Ordering góp "Đã bán 30 ngày" cho trang sản phẩm —
     * Catalog đứng trước Ordering nên không tự đọc được đơn). `resolve` tự kiểm quyền, trả [] khi không áp dụng; trang tải
     * sau khung (deferred).
     *
     * @param  Closure(int): list<Metric|Series>  $resolve
     */
    public function moduleInsights(string $resource, string $module, Closure $resolve, int $order = 100): void;

    /**
     * Thẻ số liệu của module Core cho một bản ghi, theo thứ tự khai báo; hình dạng như `Metric/Series::toArray()`.
     *
     * @return list<array<string, mixed>>
     */
    public function insights(string $resource, int $id): array;

    /**
     * Cột của module Core rồi của plugin cho một trang danh sách.
     *
     * @param  list<int>  $ids
     * @return array{columns: list<array{key: string, label: string}>, values: array<int, array<string, scalar|null>>, editValues: array<int, array<string, mixed>>, urls: array<int, array<string, string>>}
     */
    public function columns(string $resource, array $ids): array;

    /**
     * @return list<array{key: string, label: string, options: array<string, string>}>
     */
    public function filters(string $resource): array;

    /**
     * Id thoả các bộ lọc của plugin đang chọn (giao nhau); null nếu không chọn bộ lọc nào.
     *
     * @param  array<string, mixed>  $values  khoá `plugin:key` => giá trị
     * @return list<int>|null
     */
    public function filterIds(string $resource, array $values): ?array;

    /**
     * Thao tác nhân viên hiện tại được phép dùng: của module Core (chỉ `bulk`) rồi của plugin (lọc theo quyền khai báo;
     * `fields` — ô nhập hỏi trước khi chạy, 0.5.203).
     *
     * @param  'detail'|'bulk'  $scope
     * @return list<array<string, mixed>>
     */
    public function actions(string $resource, string $scope): array;

    /**
     * Công cụ tải file ở đầu danh sách (EP v3 X1) mà nhân viên hiện tại được dùng: của module Core rồi của plugin; POST
     * multipart `file` + ô phụ.
     *
     * @return list<array{key: string, label: string, accept: string, max_kb: int, help: string|null, fields: list<array<string, string>>, url: string}>
     */
    public function tools(string $resource): array;

    /**
     * Prop `extensions` của một trang danh sách: cột (của các id trên trang), bộ lọc + giá trị đang chọn, thao tác hàng
     * loạt, công cụ tải file.
     *
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $filterValues
     * @return array<string, mixed>
     */
    public function listProps(string $resource, array $ids, array $filterValues): array;

    /**
     * Tab của plugin trên trang chi tiết.
     *
     * @return list<array{key: string, label: string, rows: list<array{label: string, value: string}>}>
     */
    public function tabs(string $resource, int $id): array;
}
