<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Notification\Application\ChannelMatrix;
use Modules\Notification\Application\DeliverySettings;

/**
 * Kênh gửi: sự kiện nào gửi qua kênh nào, thứ tự kênh và cách gửi khi có nhiều kênh.
 */
final class ChannelController
{
    public function __construct(
        private readonly ChannelMatrix $matrix,
        private readonly DeliverySettings $delivery,
    ) {}

    public function index(): Response
    {
        Gate::authorize('notifications.view');

        return Inertia::render('Notification::Channels/Index', [
            'baseUrl' => route('admin.notifications.channels.index'),
            'templatesUrl' => route('admin.notifications.templates.index'),
            'channels' => $this->matrix->channels(),
            'mode' => $this->delivery->mode(),
            'marketingHours' => $this->delivery->marketingHours(),
            'rows' => $this->matrix->rows(),
            'can' => ['manage' => Gate::allows('notifications.manage')],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('notifications.manage');
        $data = $request->validate([
            'mode' => ['required', Rule::in([DeliverySettings::ALL, DeliverySettings::FIRST])],
            'order' => ['required', 'array'],
            'order.*' => ['string', 'distinct', Rule::in($this->delivery->order())],
            'marketing_hours' => ['sometimes', 'array'],
            'marketing_hours.from' => ['nullable', 'required_with:marketing_hours.to', 'date_format:H:i'],
            'marketing_hours.to' => ['nullable', 'required_with:marketing_hours.from', 'date_format:H:i', 'after:marketing_hours.from'],
        ]);
        $this->delivery->save($data['mode'], array_values($data['order']));
        if (isset($data['marketing_hours'])) {
            ['from' => $from, 'to' => $to] = [...['from' => null, 'to' => null], ...$data['marketing_hours']];
            $this->delivery->saveMarketingHours($from === null || $to === null ? null : ['from' => $from, 'to' => $to]);
        }

        return back()->with('success', __('notification::messages.delivery_saved'));
    }

    public function toggle(Request $request): RedirectResponse
    {
        Gate::authorize('notifications.manage');
        $data = $request->validate(['type' => ['required', 'string'], 'channel' => ['required', 'string'], 'on' => ['required', 'boolean']]);

        return $this->matrix->toggle($data['type'], $data['channel'], (bool) $data['on'])
            ? back()->with('success', __('notification::messages.channel_toggled'))
            : back()->with('error', __('notification::messages.template_missing'));
    }
}
