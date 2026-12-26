<?php

/*
| Core và theme không chứa luật của nước nào (ADR-062): tên văn bản luật, cơ quan nhà nước nằm ở plugin `vani.compliance-<mã nước>`.
*/
it('modules/ và theme không nhắc văn bản luật hay cơ quan nhà nước Việt Nam', function () {
    $pattern = '#nghị định|\bNĐ[ -]?\d|/NĐ-CP|\bdecree\b|/QH\d|\bLuật (thương mại|bảo vệ|giao dịch|quảng cáo|an ninh|quản lý)|(khoản|điều) \d+ (điều|luật|nghị)|vietnamese law|bộ công thương|ministry of industry|online\.gov\.vn|\bmoit#iu';
    $found = [];
    foreach (['modules', 'custom/theme'] as $root) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($root), FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace([base_path().'/', '\\'], ['', '/'], $file->getPathname());
            // Migration đã chạy không sửa lại được.
            if (! in_array($file->getExtension(), ['php', 'vue', 'ts', 'js', 'css', 'json', 'md'], true) || str_contains($path, '/migrations/') || str_contains($path, 'node_modules')) {
                continue;
            }
            foreach (file($file->getPathname()) ?: [] as $index => $line) {
                if (preg_match($pattern, $line) === 1) {
                    $found[] = $path.':'.($index + 1).' '.trim(mb_substr($line, 0, 120));
                }
            }
        }
    }

    expect($found)->toBe([]);
});
