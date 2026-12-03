<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts;

use Closure;

/**
 * Service contract: màn hình Admin của Core lấy phần mở rộng do plugin khai báo (ADR-030).
 * Tài nguyên do module sở hữu màn hình khai báo (`declareResource`, 0.3.39) — Extension (vòng 0) không biết tên tài
 * nguyên thương mại nào (R29). Id truyền cho plugin là id nội bộ (int) của bản ghi Core. Chỉ trả phần của plugin đang bật.
 */
interface AdminScreen
{
    /**
     * @deprecated 0.3.39 — danh sách cố định cũ, không còn dùng để kiểm tra; đọc `resources()`. Gỡ ở 1.0.
     */
    #[\Deprecated(message: 'đọc AdminScreen::resources(); gỡ ở Extension API 2.0', since: '0.3.39')]
    public const array RESOURCES = ['product', 'order', 'customer'];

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
     * Cột của plugin cho một trang danh sách.
     *
     * @param  list<int>  $ids
     * @return array{columns: list<array{key: string, label: string}>, values: array<int, array<string, scalar|null>>}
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
     * Thao tác nhân viên hiện tại được phép dùng.
     *
     * @param  'detail'|'bulk'  $scope
     * @return list<array{key: string, label: string, confirm: bool, url: string}>
     */
    public function actions(string $resource, string $scope): array;

    /**
     * Công cụ tải file của plugin ở đầu danh sách (EP v3 X1) mà nhân viên hiện tại được dùng; POST multipart `file` + ô phụ.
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

    /**
     * Nút liên kết của plugin ở đầu trang sửa (vd. "Nội dung trang" mở màn hình riêng của plugin). Liên kết closure trả
     * null bị bỏ (không áp dụng cho bản ghi này).
     *
     * @return list<array{key: string, label: string, url: string}>
     */
    public function links(string $resource, int $id): array;
}
