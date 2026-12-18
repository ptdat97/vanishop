<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * L101: tên mọi ngôn ngữ dạng văn bản thường để Admin tìm theo tên — cột `translations` lưu JSON mã hoá \uXXXX nên LIKE
 * không khớp chữ có dấu (và khớp nhầm khoá JSON). Model ghi lại khi lưu; điền cho bản ghi đã có.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plg_lookbooks', function (Blueprint $table): void {
            $table->string('search_name', 1000)->default('');
        });

        DB::table('plg_lookbooks')->select(['id', 'translations'])->orderBy('id')->each(function (object $row): void {
            $names = array_map(fn (mixed $fields): string => is_array($fields) ? trim((string) ($fields['name'] ?? '')) : '', (array) json_decode((string) $row->translations, true));
            DB::table('plg_lookbooks')->where('id', $row->id)->update(['search_name' => mb_substr(implode(' ', array_unique(array_filter($names))), 0, 1000)]);
        });
    }

    public function down(): void
    {
        Schema::table('plg_lookbooks', function (Blueprint $table): void {
            $table->dropColumn('search_name');
        });
    }
};
