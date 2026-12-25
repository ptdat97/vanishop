<?php

declare(strict_types=1);

namespace Modules\Shared\Http;

use Illuminate\Http\RedirectResponse;

/**
 * Kết quả thao tác hàng loạt của Admin: câu tóm tắt và từng mục bị bỏ qua kèm lý do. Có mục bị bỏ qua thì Admin mở hộp kết
 * quả (`BulkResultDialog`) thay cho thông báo thành công; không có thì chỉ hiện thông báo.
 *
 * Plugin được dùng (PLUGIN_PUBLIC_SUPPORT trong tests/Architecture/plugin-api.php).
 */
final class BulkResult
{
    /** Khoá flash trong session; middleware Inertia chuyển thành `bulkResult`. */
    public const string FLASH = 'bulk_result';

    /** @var list<array{label: string, reason: string, url: string|null}> */
    private array $skipped = [];

    /** `$label`: thứ nhân viên nhận ra được (số đơn, mã vận đơn); `$url`: trang của mục đó. */
    public function skip(string $label, string $reason, ?string $url = null): void
    {
        $this->skipped[] = ['label' => $label, 'reason' => $reason, 'url' => $url];
    }

    /**
     * Dữ liệu cho `SkippedItems` khi báo ngay trong hộp thoại, vd. xem trước.
     *
     * @return list<array{label: string, reason: string, url: string|null}>
     */
    public function skipped(): array
    {
        return $this->skipped;
    }

    public function flash(RedirectResponse $redirect, string $message): RedirectResponse
    {
        $redirect->with('success', $message);

        return $this->skipped === [] ? $redirect : $redirect->with(self::FLASH, ['message' => $message, 'skipped' => $this->skipped]);
    }
}
