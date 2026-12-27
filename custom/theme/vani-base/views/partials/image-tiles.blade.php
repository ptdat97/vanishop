{{-- Nhóm ô ảnh theo bố cục: $layout = rail (dải trượt ngang) | grid (lưới đều) | mosaic (một ô lớn và các ô nhỏ, tối đa 7); $items, $label (tên dải cho
     trình đọc màn hình). $itemView vẽ một ô, nhận $item, $class, $layout (như partial ảnh) và $small (ô nhỏ của lưới ghép). $gridClass thay lớp lưới đều. --}}
@if ($layout === 'rail')
    <div class="vani-rail vani-rail-wide" data-vani-rail>
        <div class="vani-rail-track" data-rail-track tabindex="0" role="region" aria-label="{{ $label }}">
            @foreach ($items as $item)
                @include($itemView, ['item' => $item, 'class' => 'vani-tile-portrait', 'layout' => [null, 3, 1], 'small' => false])
            @endforeach
        </div>
        @include('theme::partials.rail-controls')
    </div>
@elseif ($layout === 'mosaic')
    <div class="vani-mosaic" data-count="{{ count($items) }}">
        @foreach ($items as $item)
            @include($itemView, ['item' => $item, 'class' => '', 'layout' => $loop->first ? [null, 2, 1] : [null, 4, 2], 'small' => ! $loop->first])
        @endforeach
    </div>
@else
    <div class="{{ $gridClass ?? 'vani-tile-grid' }}" data-count="{{ count($items) }}">
        @foreach ($items as $item)
            @include($itemView, ['item' => $item, 'class' => isset($gridClass) ? '' : 'vani-tile-portrait', 'layout' => isset($gridClass) ? [null, 2, 1] : [null, 3, 2], 'small' => false])
        @endforeach
    </div>
@endif
