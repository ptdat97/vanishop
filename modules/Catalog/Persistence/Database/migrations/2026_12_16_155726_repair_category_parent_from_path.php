<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Sửa dữ liệu: trước bản sửa này, đổi danh mục cha ghi `path`/`depth` mới nhưng giữ `parent_id` cũ (cây Admin dựng theo
| `parent_id` lệch với bộ lọc dựng theo `path`). `path` là nguồn đúng: lấy cha từ đoạn áp cuối.
*/
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('categories')->orderBy('id')->get(['id', 'parent_id', 'path']) as $category) {
            $ids = array_map('intval', explode('/', trim((string) $category->path, '/')));
            $parentId = count($ids) > 1 ? $ids[count($ids) - 2] : null;
            if ($parentId !== ($category->parent_id === null ? null : (int) $category->parent_id)) {
                DB::table('categories')->where('id', $category->id)->update(['parent_id' => $parentId]);
            }
        }
    }

    public function down(): void
    {
        // Chỉ sửa dữ liệu lệch; không có trạng thái để trả lại.
    }
};
