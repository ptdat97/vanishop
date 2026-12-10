<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Http\Controllers\Storefront;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Plugin\Loyalty\Application\AccountSummary;

/**
 * Trang "Điểm thưởng" trong tài khoản khách: in dữ liệu của Storefront API (cùng nguồn AccountSummary).
 */
final class LoyaltyAccountController
{
    public function __construct(private readonly AccountSummary $summary) {}

    public function index(Request $request): View
    {
        $customerId = (int) $request->attributes->get('customer')->id;
        $page = max(1, min(10_000, (int) $request->query('page', '1')));

        $ledger = $this->summary->ledger($customerId, $page);
        $last = max(1, (int) ceil($ledger['meta']['total'] / $ledger['meta']['per_page']));
        $link = fn (int $target): string => $request->fullUrlWithQuery(['page' => $target]);

        return view('vani-loyalty::account', [
            'summary' => $this->summary->of($customerId),
            'ledger' => $ledger,
            'pages' => ['newer' => $page > 1 ? $link($page - 1) : null, 'older' => $page < $last ? $link($page + 1) : null],
        ]);
    }
}
