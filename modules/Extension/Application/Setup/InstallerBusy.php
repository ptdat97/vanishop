<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Setup;

use RuntimeException;

/** Một request khác đang chạy bước cài đặt. */
final class InstallerBusy extends RuntimeException {}
