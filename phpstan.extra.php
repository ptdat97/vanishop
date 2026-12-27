<?php

declare(strict_types=1);

// Nạp từ phpstan.neon: chỉ phân tích plugin tuỳ chọn khi có mã nguồn (ADR-063).
return ['parameters' => ['paths' => glob(__DIR__.'/custom/plugin/*/vanishop.json') === [] ? [] : [__DIR__.'/custom/plugin']]];
