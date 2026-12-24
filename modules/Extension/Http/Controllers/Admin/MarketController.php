<?php

declare(strict_types=1);

namespace Modules\Extension\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Extension\Application\Settings\MarketAdmin;
use Modules\Extension\Contracts\SettingPermissions;
use Modules\Shared\Support\Countries;

/**
 * Admin → Cài đặt → Thị trường và tỷ giá (ADR-061).
 */
final class MarketController
{
    /** Trần một tỷ giá (minor unit tiền cửa hàng cho 1 đơn vị ngoại tệ): chặn gõ thừa số và tràn số khi quy đổi. */
    private const int MAX_RATE = 1_000_000_000;

    public function index(MarketAdmin $markets): Response
    {
        abort_unless(Gate::any([SettingPermissions::ALL, SettingPermissions::MARKETS]), 403);

        return Inertia::render('Extension::Settings/Markets', [
            'baseUrl' => route('admin.settings.index'),
            'markets' => $markets->present(),
            'countries' => Countries::options(),
        ]);
    }

    public function update(Request $request, MarketAdmin $markets, string $market): RedirectResponse
    {
        abort_unless(Gate::any([SettingPermissions::ALL, SettingPermissions::MARKETS]), 403);
        $data = $request->validate([
            'countries' => ['present', 'array', 'max:249'],
            'countries.*' => ['string', 'size:2'],
            'is_active' => ['required', 'boolean'],
        ]);
        $markets->save($market, array_values($data['countries']), (bool) $data['is_active']);

        return back()->with('success', __('extension::texts.settings_controller.settings_saved'));
    }

    public function addRate(Request $request, MarketAdmin $markets, string $market): RedirectResponse
    {
        abort_unless(Gate::any([SettingPermissions::ALL, SettingPermissions::MARKETS]), 403);
        $data = $request->validate(['amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_RATE]], attributes: ['amount' => __('extension::texts.markets.rate')]);
        $markets->addRate($market, (int) $data['amount']);

        return back()->with('success', __('extension::texts.markets.rate_saved'));
    }
}
