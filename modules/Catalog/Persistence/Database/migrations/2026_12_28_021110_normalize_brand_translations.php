<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Support\StoreLocale;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('brand_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 8);
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 512)->nullable();
            $table->unique(['brand_id', 'locale']);
        });

        $locale = StoreLocale::default();
        DB::table('brands')->select(['id', 'name', 'description', 'meta_title', 'meta_description'])
            ->orderBy('id')->chunkById(500, function (Collection $brands) use ($locale): void {
                DB::table('brand_translations')->insert($brands->map(fn (object $brand): array => [
                    'brand_id' => $brand->id,
                    'locale' => $locale,
                    'name' => $brand->name,
                    'description' => $brand->description,
                    'meta_title' => $brand->meta_title,
                    'meta_description' => $brand->meta_description,
                ])->all());
            });

        Schema::table('brands', function (Blueprint $table): void {
            $table->dropColumn(['name', 'description', 'meta_title', 'meta_description']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('brands', function (Blueprint $table): void {
            $table->string('name')->nullable();
            $table->text('description')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 512)->nullable();
        });

        $locale = StoreLocale::default();
        DB::table('brand_translations')->where('locale', $locale)->orderBy('brand_id')
            ->chunkById(500, function (Collection $translations): void {
                foreach ($translations as $translation) {
                    DB::table('brands')->where('id', $translation->brand_id)->update([
                        'name' => $translation->name,
                        'description' => $translation->description,
                        'meta_title' => $translation->meta_title,
                        'meta_description' => $translation->meta_description,
                    ]);
                }
            }, 'brand_id');

        Schema::table('brands', function (Blueprint $table): void {
            $table->string('name')->nullable(false)->change();
        });
        Schema::dropIfExists('brand_translations');
    }
};
