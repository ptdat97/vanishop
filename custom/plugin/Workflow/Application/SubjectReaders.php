<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use Modules\Catalog\Contracts\CategoryDirectory;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Customer\Contracts\CustomerSegments;
use Modules\Ordering\Contracts\OrderReader;

final class SubjectReaders
{
    public function __construct(
        private readonly OrderReader $orders,
        private readonly CustomerSegments $segments,
        private readonly VariantDirectory $variants,
        private readonly CategoryDirectory $categories,
    ) {}

    public function for(RunSubject $subject): SubjectReader
    {
        return new SubjectReader($subject, $this->orders, $this->segments, $this->variants, $this->categories);
    }
}
