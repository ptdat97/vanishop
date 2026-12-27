<?php

use Modules\Extension\Testing\RichTextEditorContract;
use Plugin\TiptapEditor\TiptapEditor;

RichTextEditorContract::define('vani.tiptap-editor', fn (): TiptapEditor => new TiptapEditor);
