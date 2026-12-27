<?php

declare(strict_types=1);

namespace Modules\Pricing\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pricing\Application\PriceExplanations;
use Modules\Pricing\Contracts\CustomerGroupDirectory;
use Modules\Shared\Http\ListPage;

/**
 * Giải thích giá: vì sao SKU đang có giá này, cho khách thường hoặc một nhóm khách. Mở từ trang sản phẩm hoặc tab ở mục Giá bán.
 */
final class PriceExplanationController
{
    public function index(Request $request, PriceExplanations $explanations, CustomerGroupDirectory $groups): Response
    {
        Gate::authorize('pricing.view');
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'group' => ['nullable', 'integer', 'min:1'],
        ]);
        $text = trim((string) ($data['q'] ?? ''));
        $group = isset($data['group']) ? (int) $data['group'] : null;
        $page = $explanations->page($text, $group, ListPage::perPage($request));

        return Inertia::render('Pricing::Explain/Index', [
            'filters' => ['q' => $text, 'group' => $group],
            'groups' => array_map(fn (array $row): array => ['id' => $row['id'], 'label' => $row['name']], $groups->groups()),
            'pagination' => ListPage::props($page),
            'rows' => $page->items(),
            'baseUrl' => route('admin.pricing.explain'),
        ]);
    }
}
