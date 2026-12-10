<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Modules\Notification\Contracts\Data\NotificationType;
use Modules\Notification\Contracts\NotificationCatalog;
use Plugin\Workflow\Domain\Steps;
use Plugin\Workflow\Persistence\WorkflowRule;

/**
 * Mỗi bước "Gửi tin" là một loại tin của Core (spec §7.4): mã `vani_workflow_<ulid>` (mã loại tin của Core chỉ nhận
 * `[a-z0-9_]`), khai báo lúc boot từ danh sách đã cache — màn Admin → Thông báo soạn mẫu, hàng đợi gửi tin dùng nội dung
 * đã render lúc xếp hàng nên không cần danh mục.
 */
final class NotificationTypes
{
    private const string CACHE_KEY = 'vani.workflow.notification_types';

    public const array VARIABLES = ['customer_name', 'order_number', 'order_total', 'order_url', 'voucher_code', 'voucher_expires_at'];

    public function __construct(private readonly NotificationCatalog $catalog) {}

    public function defineAll(): void
    {
        foreach ($this->cached() as $code => [$rule, $step]) {
            $label = __('vani-workflow::texts.notification_label', ['rule' => $rule, 'step' => $step]);
            $this->catalog->define(new NotificationType($code, $label, self::VARIABLES, [
                'mail' => ['subject' => 'vani-workflow::texts.default_subject', 'body' => 'vani-workflow::texts.default_body'],
            ]));
        }
    }

    /** Luật đổi: cache cũ bỏ, khai báo lại ngay cho request hiện tại. */
    public function refresh(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->defineAll();
    }

    /**
     * @return array<string, array{0: string, 1: int}> mã loại tin => [tên luật, số bước]
     */
    private function cached(): array
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }
        try {
            $types = $this->collect();
        } catch (QueryException) {
            return []; // chưa migrate
        }
        Cache::forever(self::CACHE_KEY, $types);

        return $types;
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    private function collect(): array
    {
        $types = [];
        foreach (WorkflowRule::query()->orderBy('id')->get(['id', 'name', 'actions']) as $rule) {
            foreach ($rule->actions as $index => $action) {
                if ($action['type'] === Steps::NOTIFY) {
                    $types[Steps::notificationType($action['id'])] = [$rule->name, $index + 1];
                }
            }
        }

        return $types;
    }
}
