<?php

declare(strict_types=1);

namespace Plugin\TiptapEditor;

use Modules\Extension\Contracts\RichTextEditor;
use Modules\Extension\PluginServiceProvider;

final class TiptapEditorServiceProvider extends PluginServiceProvider
{
    protected function pluginId(): string
    {
        return 'vani.tiptap-editor';
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-tiptap-editor');
        $this->contribute(RichTextEditor::TAG, TiptapEditor::class);
    }
}
