<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts\Data;

use InvalidArgumentException;
use Modules\Shared\Contracts\PluginApi;

/**
 * Một tác vụ vận hành hiện ở Admin → Hệ thống → Tác vụ vận hành: lệnh Artisan chạy theo lịch hoặc chạy tay để giữ dữ liệu
 * đúng (hết hạn thanh toán, dựng lại danh sách sản phẩm, dọn log…). Lệnh quản trị hệ thống (cài đặt, bật/tắt plugin, nhân
 * viên) không khai ở đây.
 *
 * `command` là dòng lệnh đúng như khi đăng ký lịch (vd. `vani:product-views:flush --compact`): trang đọc lịch chạy và ghi
 * nhận lượt chạy theo dòng này. `manualCommand` là dòng lệnh khi nhân viên bấm "Chạy ngay" (mặc định bằng `command`), vd.
 * tính lại mọi bộ sưu tập bằng `--all`. Tham số cố định — nhân viên không nhập tham số. `label`, `description` là khoá dịch.
 *
 * `run` — loại chạy khi bấm "Chạy ngay":
 * - `RUN_BACKGROUND` (Chạy ngầm, mặc định): job trên queue `bulk`, tối đa 600 giây.
 * - `RUN_NOW` (Chạy luôn): chạy trong request của Admin, tối đa 30 giây, kết quả có ngay, không cần worker. Chỉ khai cho việc
 *   xong trong vài giây kể cả khi dữ liệu lớn và không gọi dịch vụ ngoài. Bấm nhiều tác vụ mà hết thời gian của request thì
 *   phần còn lại tự chuyển sang chạy ngầm.
 *
 * `unlimited` — tác vụ chạy ngầm có thể mất hàng giờ (tạo trước ảnh): job mở tiến trình tách rời, không giới hạn thời gian.
 * Tiến trình này không giữ khoá `withoutOverlapping`, nên chỉ khai cho tác vụ không có lịch.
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

    /** Chạy luôn: trong request Admin. */
    public const string RUN_NOW = 'now';

    /** Chạy ngầm: job trên queue `bulk`. */
    public const string RUN_BACKGROUND = 'background';

    /** Thứ tự hiển thị các loại chạy. */
    public const array RUN_TYPES = [self::RUN_NOW, self::RUN_BACKGROUND];

    public string $manualCommand;

    public function __construct(
        public string $key,
        public string $command,
        public string $label,
        public string $description,
        public string $group,
        ?string $manualCommand = null,
        public bool $runnable = true,
        public string $run = self::RUN_BACKGROUND,
        public bool $unlimited = false,
    ) {
        if (preg_match('/^[a-z0-9][a-z0-9._-]{0,127}$/', $key) !== 1) {
            throw new InvalidArgumentException("Mã tác vụ vận hành không hợp lệ: {$key}");
        }
        if (! in_array($group, self::GROUPS, true)) {
            throw new InvalidArgumentException("Nhóm tác vụ vận hành không hợp lệ: {$group}");
        }
        if (! in_array($run, self::RUN_TYPES, true)) {
            throw new InvalidArgumentException("Loại chạy tác vụ vận hành không hợp lệ: {$run}");
        }
        if ($unlimited && $run !== self::RUN_BACKGROUND) {
            throw new InvalidArgumentException("Tác vụ vận hành {$key} không giới hạn thời gian phải là loại chạy ngầm.");
        }
        foreach ([$command, $manualCommand ?? $command] as $line) {
            if (preg_match('/^[a-z0-9][a-z0-9:_-]*( --[a-z0-9-]+(=[A-Za-z0-9_.,-]+)?)*$/', $line) !== 1) {
                throw new InvalidArgumentException("Dòng lệnh tác vụ vận hành không hợp lệ: {$line}");
            }
        }
        $this->manualCommand = $manualCommand ?? $command;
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
