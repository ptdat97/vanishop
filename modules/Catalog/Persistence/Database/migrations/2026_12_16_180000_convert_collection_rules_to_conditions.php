<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Điều kiện bộ sưu tập tự động đổi từ `{category_ids, brand_ids}` (luôn khớp cả hai nhóm) sang danh sách điều kiện
| `{match, conditions, in_stock_only, include, exclude}`. Giữ nguyên nghĩa: mỗi nhóm có id thành một điều kiện, khớp tất cả.
*/
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('collections')->whereNotNull('rules')->orderBy('id')->get(['id', 'rules']) as $collection) {
            $rules = json_decode((string) $collection->rules, true);
            if (! is_array($rules) || array_key_exists('conditions', $rules)) {
                continue;
            }
            $conditions = [];
            foreach (['category' => 'category_ids', 'brand' => 'brand_ids'] as $type => $key) {
                $ids = array_values(array_map('intval', (array) ($rules[$key] ?? [])));
                if ($ids !== []) {
                    $conditions[] = ['type' => $type, 'ids' => $ids];
                }
            }
            DB::table('collections')->where('id', $collection->id)->update(['rules' => json_encode([
                'match' => 'all',
                'conditions' => $conditions,
                'in_stock_only' => false,
                'include' => [],
                'exclude' => [],
            ])]);
        }
    }

    public function down(): void
    {
        // Dạng cũ không biểu diễn được điều kiện mới; dev không cần quay lại (ADR-055).
    }
};
