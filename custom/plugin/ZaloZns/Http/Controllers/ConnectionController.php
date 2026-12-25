<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Support\StoreClock;
use Plugin\ZaloZns\Connection\ZaloAccount;
use Plugin\ZaloZns\Connection\ZaloSettings;
use Plugin\ZaloZns\Jobs\SyncAccount;
use Plugin\ZaloZns\Messaging\MessagingOverview;
use Plugin\ZaloZns\ZaloZnsServiceProvider;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Admin → Hệ thống → Zalo: kết nối Official Account, mẫu tin đã duyệt, tin đã gửi. */
final class ConnectionController
{
    private const string OAUTH_SESSION = 'vani.zalo-zns.oauth';

    public function __construct(private readonly ZaloAccount $account, private readonly ZaloSettings $settings) {}

    public function index(Request $request, MessagingOverview $overview): Response
    {
        Gate::authorize('zalo_zns.manage');
        $connection = $this->account->connection();
        $messages = $overview->messages(ListPage::perPage($request));

        return Inertia::render('ZaloZns::Index', [
            'account' => [
                'configured' => $this->settings->appId() !== '' && $this->settings->appSecret() !== '',
                'connected' => $this->account->connected(),
                'oa_id' => $connection?->oa_id,
                'expires_at' => StoreClock::format($connection?->refresh_expires_at, 'date'),
                'synced_at' => StoreClock::format($connection?->synced_at),
                'daily_quota' => $connection?->daily_quota,
                'remaining_quota' => $connection?->remaining_quota,
                'last_error' => $connection?->last_error,
            ],
            'templates' => $overview->templates(),
            'pagination' => ListPage::props($messages),
            'messages' => $overview->rows(array_values($messages->items())),
            'urls' => [
                'connect' => route('admin.plugins.vani-zalo-zns.connect'), 'disconnect' => route('admin.plugins.vani-zalo-zns.disconnect'),
                'sync' => route('admin.plugins.vani-zalo-zns.sync'), 'settings' => route('admin.plugins.settings', ZaloZnsServiceProvider::ID),
                'callback' => route('admin.plugins.vani-zalo-zns.callback'), 'webhook' => route('integrations.vani-zalo-zns.webhook'),
            ],
        ]);
    }

    public function connect(Request $request): HttpResponse
    {
        Gate::authorize('zalo_zns.manage');
        if ($this->settings->appId() === '' || $this->settings->appSecret() === '') {
            return back()->with('error', __('vani-zalo-zns::texts.health.credentials_missing'));
        }
        $state = Str::random(40);
        $verifier = Str::random(43);
        $request->session()->put(self::OAUTH_SESSION, ['state' => $state, 'verifier' => $verifier]);

        return Inertia::location($this->account->authorizationUrl(route('admin.plugins.vani-zalo-zns.callback'), $state, $verifier));
    }

    public function callback(Request $request, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('zalo_zns.manage');
        /** @var array{state: string, verifier: string}|null $pending */
        $pending = $request->session()->pull(self::OAUTH_SESSION);
        $code = $request->query('code');
        $state = $request->query('state');
        $oaId = $request->query('oa_id');

        $connected = $pending !== null && is_string($state) && hash_equals($pending['state'], $state) && is_string($code) && $code !== ''
            && $this->account->connect($code, $pending['verifier'], is_string($oaId) ? mb_substr($oaId, 0, 40) : null);
        if (! $connected) {
            return redirect()->route('admin.plugins.vani-zalo-zns.index')->with('error', __('vani-zalo-zns::texts.connect_failed'));
        }
        $connection = $this->account->connection();
        $audit->record('zalo_zns.connected', 'zalo_connection', $connection?->id, ['oa_id' => $connection?->oa_id]);
        SyncAccount::dispatch();

        return redirect()->route('admin.plugins.vani-zalo-zns.index')->with('success', __('vani-zalo-zns::texts.connected'));
    }

    public function disconnect(AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('zalo_zns.manage');
        $connection = $this->account->connection();
        $this->account->disconnect();
        $audit->record('zalo_zns.disconnected', 'zalo_connection', $connection?->id, ['oa_id' => $connection?->oa_id]);

        return back()->with('success', __('vani-zalo-zns::texts.disconnected'));
    }

    public function sync(): RedirectResponse
    {
        Gate::authorize('zalo_zns.manage');
        SyncAccount::dispatch();

        return back()->with('success', __('vani-zalo-zns::texts.syncing'));
    }
}
