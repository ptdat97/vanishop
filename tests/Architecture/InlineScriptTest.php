<?php

use Symfony\Component\Finder\Finder;

require_once __DIR__.'/../plugins.php';

/*
| CSP (security §5.1) chỉ cho script nạp từ file cùng nguồn: view không có mã chạy được viết thẳng trong trang. Thẻ dữ liệu
| (`type="application/json"`, `application/ld+json`) không phải mã chạy.
*/

it('view Blade không có <script> inline chạy được, thuộc tính on…= hay link javascript:', function () {
    $violations = [];
    $views = Finder::create()->files()->name('*.blade.php')->in([base_path('resources/views'), base_path('modules'), ...array_map(base_path(...), customRoots())])
        ->notPath(['vendor/pulse', 'livewire/pulse']);
    foreach ($views as $view) {
        $source = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $view->getContents());
        preg_match_all('/<script\b(?![^>]*\bsrc=)(?![^>]*type="application\/(?:ld\+)?json")|<[a-z][^<>]*\son[a-z]+\s*=\s*["\']|href\s*=\s*["\']javascript:/i', $source, $matches);
        foreach ($matches[0] as $match) {
            $violations[] = str_replace(base_path().'/', '', $view->getPathname()).': '.trim($match);
        }
    }

    expect(count(iterator_to_array($views)))->toBeGreaterThan(50)->and($violations)->toBe([]);
});
