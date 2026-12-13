<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Persistence\Models\CustomerGroup;
use Modules\Extension\Contracts\DemoStore;

/** Dữ liệu demo do các seeder của dự án tạo, cho `DemoContent` của plugin. */
final class SeededDemoStore implements DemoStore
{
    public function productIds(): array
    {
        return DemoCatalog::productIds();
    }

    public function activeProductIds(array $codes): array
    {
        return DemoCatalog::activeProductIdsByCode($codes);
    }

    public function productImages(): array
    {
        return DemoCatalog::byProduct();
    }

    public function covers(int $count, int $offset = 0): array
    {
        return DemoCatalog::covers($count, $offset);
    }

    public function categoryId(string $slug): ?int
    {
        return DemoCatalog::categoryId($slug);
    }

    public function customerId(string $email): ?int
    {
        $id = Customer::query()->where('email', $email)->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    public function customerGroupId(string $code): ?int
    {
        $id = CustomerGroup::query()->where('code', $code)->value('id');

        return $id === null ? null : (int) $id;
    }
}
