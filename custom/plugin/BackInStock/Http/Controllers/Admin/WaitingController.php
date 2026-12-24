<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\StoreClock;
use Plugin\BackInStock\Infrastructure\RestockNotifier;
use Plugin\BackInStock\Infrastructure\SellableStock;
use Plugin\BackInStock\Infrastructure\Subscriptions;
use Plugin\BackInStock\Infrastructure\WaitingDemand;
use Plugin\BackInStock\Persistence\Subscription;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin → Catalog → Khách chờ hàng (đặc tả §4). Trang tổng không có email/SĐT; trang một SKU chỉ hiện liên hệ đã che.
 */
final class WaitingController
{
    private const array SORTS = ['waiting' => 'waiting', 'oldest' => 'oldest_at', 'notified' => 'notified', 'converted' => 'converted'];

    public function __construct(private readonly WaitingDemand $demand) {}

    public function index(Request $request, CatalogReader $catalog): Response
    {
        Gate::authorize('back_in_stock.view');
        $filters = self::filters($request);
        $sort = ListSort::fromRequest($request, self::SORTS);
        $page = $this->demand->paginate($filters, $sort, ListPage::perPage($request));
        $manage = Gate::allows('back_in_stock.manage');

        return Inertia::render('BackInStock::Index', [
            'filters' => ['q' => $filters['q'], 'brand' => (string) $filters['brand'], 'category' => (string) $filters['category']],
            'sort' => $sort?->toArray(),
            'pagination' => ListPage::props($page),
            'rows' => array_map(fn (array $row): array => [
                ...$row, 'id' => $row['variant_id'], 'oldest_at' => StoreClock::format($row['oldest_at'], 'date'),
                'url' => $manage ? route('admin.plugins.vani-back-in-stock.show', $row['variant_id']) : null,
            ], $this->demand->rows(array_values($page->items()))),
            'brands' => array_map(fn (array $brand): array => ['value' => (string) $brand['id'], 'label' => $brand['name']], $catalog->brands()),
            'categories' => $this->demand->categoryOptions(),
            'exportUrl' => route('admin.plugins.vani-back-in-stock.export', array_filter($filters)),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('back_in_stock.view');
        $filters = self::filters($request);

        return response()->streamDownload(function () use ($filters): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF"); // BOM để Excel đọc đúng UTF-8
            fputcsv($out, array_map(fn (string $column): string => __('vani-back-in-stock::texts.csv.'.$column), ['sku', 'product', 'options', 'available', 'waiting', 'oldest', 'notified', 'converted']), escape: '');
            foreach ($this->demand->export($filters) as $row) {
                fputcsv($out, [
                    self::cell($row['sku']), self::cell($row['product']), self::cell($row['options']), $row['available'] ?? '', $row['waiting'],
                    StoreClock::format($row['oldest_at'], 'date') ?? '', $row['notified'], $row['converted'],
                ], escape: '');
            }
            fclose($out);
        }, 'khach-cho-hang-'.StoreClock::now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(Request $request, int $variant, VariantDirectory $variants, SellableStock $stock): Response
    {
        Gate::authorize('back_in_stock.manage');
        $data = $variants->find([$variant])[$variant] ?? abort(404);
        $page = Subscription::query()->where('variant_id', $variant)
            ->orderByRaw('case when status = ? then 0 else 1 end', [Subscription::WAITING])->orderBy('id')
            ->paginate(ListPage::perPage($request))->withQueryString();

        return Inertia::render('BackInStock::Show', [
            'variant' => [
                'name' => $data->productName, 'options' => WaitingDemand::options($data), 'sku' => $data->sku,
                'in_stock' => ($stock->of([$variant])[$variant] ?? 0) > 0, 'waiting' => $this->demand->waiting([$variant])[$variant] ?? 0,
            ],
            'pagination' => ListPage::props($page),
            'subscriptions' => array_map(fn (Subscription $subscription): array => [
                'id' => $subscription->id,
                'contact' => self::masked($subscription),
                'status' => $subscription->status,
                'created_at' => StoreClock::format($subscription->created_at),
                'closed_at' => StoreClock::format($subscription->closed_at),
                'converted' => $subscription->converted_order_id !== null,
                'cancel_url' => $subscription->status === Subscription::WAITING ? route('admin.plugins.vani-back-in-stock.cancel', $subscription->id) : null,
            ], array_values($page->items())),
            'urls' => ['index' => route('admin.plugins.vani-back-in-stock.index'), 'notify' => route('admin.plugins.vani-back-in-stock.notify', $variant)],
        ]);
    }

    public function notify(int $variant, RestockNotifier $notifier): RedirectResponse
    {
        Gate::authorize('back_in_stock.manage');
        $sent = $notifier->notify($variant, now: true);

        return $sent === 0
            ? back()->with('error', __('vani-back-in-stock::texts.nothing_sent'))
            : back()->with('success', __('vani-back-in-stock::texts.sent', ['count' => $sent]));
    }

    public function cancel(Subscription $subscription, Subscriptions $subscriptions): RedirectResponse
    {
        Gate::authorize('back_in_stock.manage');
        $subscriptions->cancel($subscription);

        return back()->with('success', __('vani-back-in-stock::texts.cancelled'));
    }

    /**
     * @return array{q: string, brand: int|null, category: int|null}
     */
    private static function filters(Request $request): array
    {
        $id = fn (string $key): ?int => ctype_digit((string) $request->query($key)) ? (int) $request->query($key) : null;

        return ['q' => trim((string) $request->query('q', '')), 'brand' => $id('brand'), 'category' => $id('category')];
    }

    /** "lan@example.com" → "l***@example.com", "+84912345678" → "+84912***78". */
    private static function masked(Subscription $subscription): string
    {
        $email = $subscription->email === null ? null : mb_substr($subscription->email, 0, 1).'***'.strstr($subscription->email, '@');
        $phone = $subscription->phone === null ? null : substr($subscription->phone, 0, 6).'***'.substr($subscription->phone, -2);

        return implode(' · ', array_filter([$email, $phone]));
    }

    /** Chặn công thức khi mở file bằng bảng tính. */
    private static function cell(string $text): string
    {
        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$text : $text;
    }
}
