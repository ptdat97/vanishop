<?php

use Illuminate\Support\Facades\Route;
use Modules\Catalog\Http\Controllers\Admin\AttributeController;
use Modules\Catalog\Http\Controllers\Admin\BrandController;
use Modules\Catalog\Http\Controllers\Admin\CategoryController;
use Modules\Catalog\Http\Controllers\Admin\CollectionController;
use Modules\Catalog\Http\Controllers\Admin\FacetController;
use Modules\Catalog\Http\Controllers\Admin\LinkTypeController;
use Modules\Catalog\Http\Controllers\Admin\OptionTypeController;
use Modules\Catalog\Http\Controllers\Admin\ProductController;
use Modules\Catalog\Http\Controllers\Admin\ProductLinkController;
use Modules\Catalog\Http\Controllers\Admin\ProductSetController;
use Modules\Catalog\Http\Controllers\Admin\ProductVariantImageController;
use Modules\Catalog\Http\Controllers\Admin\ProductVideoController;
use Modules\Catalog\Http\Controllers\Admin\SearchController;

// Prefix: /{admin}/catalog — tên route: admin.catalog.*
Route::resource('categories', CategoryController::class)->except('show');

Route::resource('brands', BrandController::class)->except('show');
Route::resource('attributes', AttributeController::class)->except('show');
// Tuỳ chọn biến thể (ADR-045): loại tuỳ chọn dùng chung + giá trị.
Route::resource('option-types', OptionTypeController::class)->parameters(['option-types' => 'optionType'])->only(['index', 'store', 'update', 'destroy']);
Route::post('option-types/{optionType}/values', [OptionTypeController::class, 'storeValue'])->name('option-types.values.store');
Route::put('option-types/{optionType}/values/{value}', [OptionTypeController::class, 'updateValue'])->name('option-types.values.update');
Route::delete('option-types/{optionType}/values/{value}', [OptionTypeController::class, 'destroyValue'])->name('option-types.values.destroy');
Route::get('filters', [FacetController::class, 'index'])->name('filters.index');
Route::put('filters', [FacetController::class, 'update'])->name('filters.update');
Route::get('search', [SearchController::class, 'index'])->name('search.index');
Route::put('search/synonyms', [SearchController::class, 'updateSynonyms'])->name('search.synonyms.update');
Route::resource('link-types', LinkTypeController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['link-types' => 'linkType']);

Route::post('products/bulk-status', [ProductController::class, 'bulkStatus'])->name('products.bulk-status');
Route::post('products/bulk-edit', [ProductController::class, 'bulkEdit'])->name('products.bulk-edit');
Route::post('products/bulk-classify', [ProductController::class, 'bulkClassify'])->name('products.bulk-classify');
Route::post('products/bulk-customs', [ProductController::class, 'bulkCustoms'])->name('products.bulk-customs');
Route::post('products/bulk-delete', [ProductController::class, 'bulkDelete'])->name('products.bulk-delete');
Route::get('products/ids', [ProductController::class, 'ids'])->name('products.ids');
Route::get('products/export', [ProductController::class, 'export'])->name('products.export');
Route::post('products/import', [ProductController::class, 'import'])->name('products.import');
Route::get('products/import/runs/{run}', [ProductController::class, 'importRun'])->where('run', '[0-9a-z-]{36}')->name('products.import.runs.show');
Route::post('products/import/{token}', [ProductController::class, 'applyImport'])->where('token', '[A-Za-z0-9]{40}')->name('products.import.apply');
Route::post('products/{product}/duplicate', [ProductController::class, 'duplicate'])->name('products.duplicate');
Route::resource('products', ProductController::class)->except('show');

Route::get('products/{product}/set/candidates', [ProductSetController::class, 'candidates'])->name('products.set.candidates');
Route::put('products/{product}/set', [ProductSetController::class, 'update'])->name('products.set.update');
Route::post('products/{product}/links', [ProductLinkController::class, 'store'])->name('products.links.store');
Route::delete('products/{product}/links/{linkType}/{linked}', [ProductLinkController::class, 'destroy'])->name('products.links.destroy');

// Ảnh theo SKU (ADR-045).
Route::post('products/{product}/variants/{variant}/images', [ProductVariantImageController::class, 'store'])->name('products.variants.images.store');
Route::post('products/{product}/images/assign', [ProductVariantImageController::class, 'assign'])->name('products.images.assign');
Route::post('products/{product}/variants/{variant}/images/library', [ProductVariantImageController::class, 'attach'])->name('products.variants.images.library');
Route::put('products/{product}/variants/{variant}/images/order', [ProductVariantImageController::class, 'reorder'])->name('products.variants.images.order');
Route::post('products/{product}/variants/{variant}/images/copy', [ProductVariantImageController::class, 'copy'])->name('products.variants.images.copy');
Route::delete('products/{product}/variants/{variant}/images/{image}', [ProductVariantImageController::class, 'destroy'])->name('products.variants.images.destroy');
Route::post('products/{product}/videos', [ProductVideoController::class, 'store'])->name('products.videos.store');
Route::put('products/{product}/videos/order', [ProductVideoController::class, 'reorder'])->name('products.videos.order');
Route::delete('products/{product}/videos/{video}', [ProductVideoController::class, 'destroy'])->name('products.videos.destroy');

Route::post('collections/preview', [CollectionController::class, 'preview'])->name('collections.preview');
Route::resource('collections', CollectionController::class)->except('show');
