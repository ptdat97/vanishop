<?php

/*
| Hướng dẫn cho AI agent (.ai/README.md): Claude Code đọc CLAUDE.md, các agent khác (Codex, Cursor…) đọc AGENTS.md.
| Hai file phải giống hệt nhau để mọi agent nhận cùng luật. `php artisan boost:update` chỉ ghi lại CLAUDE.md
| (boost.json chỉ khai `claude_code`) — sau khi chạy thì chép CLAUDE.md sang AGENTS.md.
*/

it('AGENTS.md giống hệt CLAUDE.md (sau boost:update: cp CLAUDE.md AGENTS.md)', function () {
    $read = fn (string $file): string => str_replace("\r\n", "\n", (string) file_get_contents(base_path($file)));

    expect($read('AGENTS.md'))->toBe($read('CLAUDE.md'), 'AGENTS.md lệch CLAUDE.md: chép CLAUDE.md sang AGENTS.md');
});
