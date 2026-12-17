<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts\Data;

use InvalidArgumentException;
use Modules\Shared\Contracts\PluginApi;

/**
 * Một tác vụ vận hành hiện ở Admin → Hệ thống → Tác vụ vận hành: lệnh Artisan chạy theo lịch hoặc chạy tay để giữ dữ liệu
 * đúng (hết hạn thanh toán, dựng lại danh sách sản phẩm, dọn log…). Lệnh quản trị hệ thống (cài đặt, plugin, nhân viên)
 * không khai ở đây.
 *
 * `command` là dòng lệnh đúng như khi đăng ký lịch (vd. `vani:product-views:flush --compact`): trang đọc lịch chạy và ghi
 * nhận lượt chạy theo dòng này. `manualCommand` là dòng lệnh khi nhân viên bấm "Chạy ngay" (mặc định bằng `command`), vd.
 * tính lại mọi bộ sưu tập bằng `--all`. Tham số cố định — nhân viên không nhập tham số. `label`, `description` là khoá dịch.
 *
 * `run` — cách chạy khi bấm "Chạy ngay":
 * - `RUN_NOW`: chạy luôn trong request của Admin, kết quả có ngay, không cần worker. Chỉ dùng cho việc ngắn, có giới hạn
 *   (hết hạn giữ hàng, dọn log theo ngày, xoá cache): request bị giới hạn thời gian của PHP.
 * - `RUN_QUEUE` (mặc định): job trên queue `bulk`, tối đa 600 giây — việc dài hoặc gọi dịch vụ ngoài.
 * - `RUN_BACKGROUND`: job mở tiến trình riêng trên máy chủ của worker, không giới hạn thời gian — việc có thể chạy hàng giờ
 *   (tạo trước ảnh). Tiến trình nền không giữ khoá `withoutOverlapping` của lịch; tác vụ đang chạy vẫn không nhận thêm lượt.
 */
#[PluginApi]
final readonly class OperationTask
{
    /** Đơn hàng, thanh toán, giỏ hàng, đổi trả. */
    public const string ORDERS = 'orders';

    /** Tồn kho, giữ hàng. */
    public const string INVENTORY = 'inventory';

    /** Sản phẩm, giá, bộ sưu tập, ảnh, cache trang. */
    public const string CATALOG = 'catalog';

    /** Khách hàng, thành viên, marketing. */
    public const string CUSTOMERS = 'customers';

    /** Tích hợp đối tác, tự động hoá. */
    public const string INTEGRATION = 'integration';

    /** Dọn dữ liệu cũ. */
    public const string CLEANUP = 'cleanup';

    /** Giám sát, cảnh báo, sao lưu. */
    public const string MONITORING = 'monitoring';

    /** Thứ tự hiển thị các nhóm. */
    public const array GROUPS = [self::ORDERS, self::INVENTORY, self::CATALOG, self::CUSTOMERS, self::INTEGRATION, self::CLEANUP, self::MONITORING];

    /** "Chạy ngay" chạy luôn trong request Admin. */
    public const string RUN_NOW = 'now';

    /** "Chạy ngay" xếp job vào queue `bulk`. */
    public const string RUN_QUEUE = 'queue';

    /** "Chạy ngay" mở tiến trình nền không giới hạn thời gian. */
    public const string RUN_BACKGROUND = 'background';

    public string $manualCommand;

    public function __construct(
        public string $key,
        public string $command,
        public string $label,
        public string $description,
        public string $group,
        ?string $manualCommand = null,
        public bool $runnable = true,
        public string $run = self::RUN_QUEUE,
    ) {
        if (preg_match('/^[a-z0-9][a-z0-9._-]{0,127}$/', $key) !== 1) {
            throw new InvalidArgumentException("Mã tác vụ vận hành không hợp lệ: {$key}");
        }
        if (! in_array($group, self::GROUPS, true)) {
            throw new InvalidArgumentException("Nhóm tác vụ vận hành không hợp lệ: {$group}");
        }
        if (! in_array($run, [self::RUN_NOW, self::RUN_QUEUE, self::RUN_BACKGROUND], true)) {
            throw new InvalidArgumentException("Cách chạy tác vụ vận hành không hợp lệ: {$run}");
        }
        foreach ([$command, $manualCommand ?? $command] as $line) {
            if (preg_match('/^[a-z0-9][a-z0-9:_-]*( --[a-z0-9-]+(=[A-Za-z0-9_.,-]+)?)*$/', $line) !== 1) {
                throw new InvalidArgumentException("Dòng lệnh tác vụ vận hành không hợp lệ: {$line}");
            }
        }
        $this->manualCommand = $manualCommand ?? $command;
    }

    public function runsInBackground(): bool
    {
        return $this->run === self::RUN_BACKGROUND;
    }

    /** Tên lệnh Artisan, không kèm tuỳ chọn. */
    public function commandName(): string
    {
        return explode(' ', $this->command, 2)[0];
    }

    /**
     * Tuỳ chọn cố định của dòng lệnh lịch, vd. `['--compact']`.
     *
     * @return list<string>
     */
    public function options(): array
    {
        return array_map(fn (string $option): string => explode('=', $option, 2)[0], array_slice(explode(' ', $this->command), 1));
    }
}
