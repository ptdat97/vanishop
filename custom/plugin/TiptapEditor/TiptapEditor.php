<?php

declare(strict_types=1);

namespace Plugin\TiptapEditor;

use Modules\Extension\Contracts\RichTextEditor;

final class TiptapEditor implements RichTextEditor
{
    public function component(): string
    {
        return 'TiptapEditor/Editor';
    }
}
