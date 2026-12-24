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
use Modules\Shared\Support\Currencies;
use Modules\Shared\Support\StoreCurrency;
use Modules\Shared\Support\StoreLocale;

/**
 * Admin → Cài đặt → Thị trường và tỷ giá (ADR-061).
 */
final class MarketController
{
    /** Trần một tỷ giá (đơn vị tiền cửa hàng cho 1 đơn vị ngoại tệ): chặn gõ thừa số và tràn số khi quy đổi. */
    private const int MAX_RATE = 1_000_000_000;

    public function index(MarketAdmin $markets): Response
    {
        abort_unless(Gate::any([SettingPermissions::ALL, SettingPermissions::MARKETS]), 403);

        return Inertia::render('Extension::Settings/Markets', [
            'baseUrl' => route('admin.settings.index'),
            'markets' => $markets->present(),
            'countries' => Countries::options(),
            'currencies' => Currencies::options([StoreCurrency::code()]),
            'locales' => array_map(fn (array $locale): array => ['value' => $locale['code'], 'label' => $locale['label']], StoreLocale::options()),
        ]);
    }

    public function store(Request $request, MarketAdmin $markets): RedirectResponse
    {
        abort_unless(Gate::any([SettingPermissions::ALL, SettingPermissions::MARKETS]), 403);
        $data = $request->validate(['currency' => ['required', 'string', 'size:3'], 'locale' => ['required', 'string', 'max:10']], attributes: $this->attributes());
        $markets->create($data['currency'], $data['locale']);

        return back()->with('success', __('extension::texts.markets.created'));
    }

    public function update(Request $request, MarketAdmin $markets, string $market): RedirectResponse
    {
        abort_unless(Gate::any([SettingPermissions::ALL, SettingPermissions::MARKETS]), 403);
        $data = $request->validate([
            'countries' => ['present', 'array', 'max:249'],
            'countries.*' => ['string', 'size:2'],
            'is_active' => ['required', 'boolean'],
            'currency' => ['sometimes', 'required', 'string', 'size:3'],
            'locale' => ['sometimes', 'required', 'string', 'max:10'],
        ], attributes: $this->attributes());
        $markets->save($market, array_values($data['countries']), (bool) $data['is_active'], $data['currency'] ?? null, $data['locale'] ?? null);

        return back()->with('success', __('extension::texts.settings_controller.settings_saved'));
    }

    public function prefer(MarketAdmin $markets, string $market): RedirectResponse
    {
        abort_unless(Gate::any([SettingPermissions::ALL, SettingPermissions::MARKETS]), 403);
        $markets->prefer($market);

        return back()->with('success', __('extension::texts.settings_controller.settings_saved'));
    }

    public function destroy(MarketAdmin $markets, string $market): RedirectResponse
    {
        abort_unless(Gate::any([SettingPermissions::ALL, SettingPermissions::MARKETS]), 403);
        $markets->delete($market);

        return back()->with('success', __('extension::texts.markets.deleted'));
    }

    public function addRate(Request $request, MarketAdmin $markets, string $market): RedirectResponse
    {
        abort_unless(Gate::any([SettingPermissions::ALL, SettingPermissions::MARKETS]), 403);
        $data = $request->validate(['amount' => ['required', 'numeric', 'regex:/^\d+(\.\d{1,6})?$/', 'gt:0', 'max:'.self::MAX_RATE]], attributes: $this->attributes());
        $markets->addRate($market, (string) $data['amount']);

        return back()->with('success', __('extension::texts.markets.rate_saved'));
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        return ['amount' => __('extension::texts.markets.rate'), 'currency' => __('extension::texts.markets.currency'), 'locale' => __('extension::texts.markets.language')];
    }
}
