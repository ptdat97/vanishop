<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Messaging;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Shared\Support\StoreClock;
use Plugin\ZaloZns\Persistence\Message;
use Plugin\ZaloZns\Persistence\Template;

/** Mẫu tin và sổ tin cho màn Zalo trong Admin. */
final class MessagingOverview
{
    /** Đủ cho mọi mẫu của một OA; quá mức này thì tra ở Zalo. */
    private const int MAX_TEMPLATES = 500;

    /**
     * @return list<array<string, mixed>>
     */
    public function templates(): array
    {
        return array_values(Template::query()->orderBy('name')->orderBy('id')->limit(self::MAX_TEMPLATES)->get()->map(fn (Template $template): array => [
            'id' => $template->id, 'template_id' => $template->template_id, 'name' => $template->name ?? '', 'status' => $template->status,
            'enabled' => $template->status === Template::ENABLED, 'params' => implode(', ', $template->params ?? []), 'reason' => $template->reason,
        ])->all());
    }

    /**
     * @return LengthAwarePaginator<int, Message>
     */
    public function messages(int $perPage): LengthAwarePaginator
    {
        return Message::query()->latest('id')->paginate($perPage);
    }

    /**
     * @param  list<Message>  $messages
     * @return list<array<string, mixed>>
     */
    public function rows(array $messages): array
    {
        return array_map(fn (Message $message): array => [
            'id' => $message->id, 'purpose' => $message->purpose, 'template_id' => $message->template_id, 'state' => $message->state(),
            'error' => $message->error, 'created_at' => StoreClock::format($message->created_at), 'delivered_at' => StoreClock::format($message->delivered_at),
        ], $messages);
    }
}
