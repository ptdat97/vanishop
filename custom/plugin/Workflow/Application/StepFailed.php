<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use RuntimeException;

/**
 * Lỗi cấu hình của bước (khuyến mãi đã tắt, nhóm đã xoá…): thử lại không giúp gì — lượt chuyển "Lỗi" ngay.
 */
final class StepFailed extends RuntimeException {}
