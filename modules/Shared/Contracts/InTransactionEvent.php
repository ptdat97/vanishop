<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

/**
 * Domain event phát TRONG transaction của thao tác (ADR-055): listener chỉ ghi DB, không gọi mạng; listener lỗi làm thao
 * tác rollback, kể cả listener của plugin. Event không mang interface này là phản ứng phụ sau commit, lỗi của listener
 * plugin chỉ được ghi log.
 */
#[PluginApi]
interface InTransactionEvent {}
