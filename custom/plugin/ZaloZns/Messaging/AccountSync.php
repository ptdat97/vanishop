<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Messaging;

use Illuminate\Support\Str;
use Plugin\ZaloZns\Connection\ZaloAccount;
use Plugin\ZaloZns\Connection\ZaloClient;
use Plugin\ZaloZns\Persistence\Template;

/**
 * Đồng bộ mẫu tin và hạn mức từ Zalo. Chạy hằng ngày còn giữ cho refresh token không quá hạn 3 tháng khi cửa hàng ít gửi tin.
 */
final class AccountSync
{
    private const int PAGE = 100;

    private const int MAX_PAGES = 20;

    public function __construct(private readonly ZaloAccount $account, private readonly ZaloClient $client) {}

    /** @return int|null số mẫu tin; null khi chưa kết nối hoặc Zalo không trả lời */
    public function run(): ?int
    {
        if (! $this->account->connected()) {
            return null;
        }

        $seen = [];
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $reply = $this->client->get('/template/all', ['offset' => $page * self::PAGE, 'limit' => self::PAGE]);
            if (! $reply->ok) {
                $this->account->connection()?->update(['last_error' => $reply->error]);

                return null;
            }
            foreach ($reply->data as $row) {
                if (is_array($row) && is_scalar($row['templateId'] ?? null)) {
                    $seen[] = (string) $row['templateId'];
                    $this->store($row);
                }
            }
            if (count($reply->data) < self::PAGE) {
                break;
            }
        }
        Template::query()->whereNotIn('template_id', $seen)->delete();

        $quota = $this->client->get('/message/quota');
        $this->account->connection()?->update([
            'synced_at' => now(), 'last_error' => null,
            ...($quota->ok ? ['daily_quota' => $quota->text('dailyQuota'), 'remaining_quota' => $quota->text('remainingQuota')] : []),
        ]);

        return count($seen);
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    private function store(array $row): void
    {
        $template = Template::query()->firstOrNew(['template_id' => (string) $row['templateId']]);
        $status = strtoupper((string) ($row['status'] ?? ''));
        // Mẫu đã duyệt không sửa được tham số, nên chỉ đọc chi tiết một lần cho mỗi lần mẫu đổi trạng thái.
        if ($template->params === null || $template->status !== $status) {
            $detail = $this->client->get('/template/info/v2', ['template_id' => $template->template_id]);
            if ($detail->ok) {
                $params = $detail->data['listParams'] ?? [];
                $template->params = array_values(array_filter(array_map(
                    fn (mixed $param): string => is_array($param) ? (string) ($param['name'] ?? '') : '', is_array($params) ? $params : [],
                )));
                $template->tag = $detail->text('templateTag');
            }
        }
        $template->fill([
            'name' => Str::limit((string) ($row['templateName'] ?? ''), 180), 'status' => $status, 'synced_at' => now(),
        ])->save();
    }
}
