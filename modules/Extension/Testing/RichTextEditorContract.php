<?php

declare(strict_types=1);

namespace Modules\Extension\Testing;

use Closure;
use Modules\Extension\Contracts\RichTextEditor;

final class RichTextEditorContract
{
    /** @param  Closure(): RichTextEditor  $editor */
    public static function define(string $label, Closure $editor): void
    {
        describe("RichTextEditor contract: {$label}", function () use ($editor): void {
            it('trỏ tới component Vue của plugin trong thư mục editor', function () use ($editor): void {
                $key = $editor()->component();
                expect($key)->toMatch('/^[a-zA-Z0-9_-]+\/[a-zA-Z0-9_-]+$/D');
                [$plugin, $component] = explode('/', $key);
                $files = array_map(fn (string $path): string => "{$path}/{$plugin}/Resources/js/AdminEditors/{$component}.vue", (array) config('vanishop.plugins.paths'));
                expect(array_filter($files, is_file(...)))->not->toBeEmpty();
            });
        });
    }
}
