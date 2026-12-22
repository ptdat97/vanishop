<div class="border-t border-border" data-cnav-rows-box hidden>
    <ul data-cnav-rows>
    </ul>
    <template data-cnav-template="row">
        <li>
            <a class="flex min-h-12 items-center justify-between border-b border-border px-4 text-sm text-foreground" data-cnav-link>
                <span data-cnav-name></span>
                <span class="rounded-[var(--radius-theme)] bg-subtle px-1.5 text-[9px] font-medium uppercase text-muted" data-cnav-badge="new" hidden>{{ __('theme::catalog.new') }}</span>
                <span class="rounded-[var(--radius-theme)] bg-subtle px-1.5 text-[9px] font-medium uppercase text-muted" data-cnav-badge="sale" hidden>{{ __('theme::catalog.sale') }}</span>
            </a>
        </li>
    </template>
</div>
