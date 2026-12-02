<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Laravel\Pulse\Contracts\Storage;
use Laravel\Pulse\Pulse;

/**
 * Chuyển số liệu Pulse từ Redis vào DB khi `PULSE_INGEST_DRIVER=redis` — chạy mỗi phút bằng scheduler, không cần thêm
 * tiến trình `pulse:work` dưới supervisor.
 *
 * Ghi thẳng vào DB (`storage`, mặc định của Pulse) thì mỗi request cộng dồn vào cùng các dòng `pulse_aggregates`: các
 * request đồng thời chờ khoá dòng của nhau, cả lượt trúng cache trang cũng phải mở kết nối MySQL và ghi.
 */
final class PulseDigestCommand extends Command
{
    protected $signature = 'vani:pulse:digest
        {--trim : Xoá số liệu cũ hơn hạn giữ (pulse.storage.trim.keep)}';

    protected $description = 'Đưa số liệu Pulse đang chờ trong Redis vào DB';

    public function handle(Pulse $pulse, Storage $storage): int
    {
        $processed = $pulse->digest();
        if ($this->option('trim')) {
            $storage->trim();
        }
        $this->line("Đã xử lý {$processed} bản ghi Pulse.");

        return self::SUCCESS;
    }
}
