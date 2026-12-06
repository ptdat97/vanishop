<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts;

use Modules\Shared\Contracts\PluginApi;

#[PluginApi]
interface RichTextEditor
{
    public const string TAG = 'vani.admin.rich_text.editors';

    /** Component tương đối dưới Resources/js/AdminEditors của plugin theo dạng Plugin/Component. */
    public function component(): string;
}
