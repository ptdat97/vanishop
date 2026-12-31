{{-- Trình đọc email: bố cục bằng bảng, style đặt trên từng thẻ, không dùng biến CSS, class hay ảnh nền. --}}
@php($font = "font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;")
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>{{ $subject }}</title>
</head>
<body style="margin:0;padding:0;background-color:{{ $colors['subtle'] }};">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:{{ $colors['subtle'] }};">
<tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background-color:{{ $colors['surface'] }};border:1px solid {{ $colors['border'] }};border-radius:{{ $radius }};">
<tr><td align="center" style="padding:24px;border-bottom:1px solid {{ $colors['border'] }};{{ $font }}font-size:20px;line-height:28px;font-weight:600;">
<a href="{{ $homeUrl }}" style="color:{{ $colors['primary'] }};text-decoration:none;">@if ($logo)<img src="{{ $logo }}" alt="{{ $store }}" height="40" style="display:inline-block;height:40px;width:auto;max-width:240px;border:0;">@else{{ $store }}@endif</a>
</td></tr>
<tr><td style="padding:24px;{{ $font }}font-size:16px;line-height:24px;color:#181816;">
@foreach ($blocks as $block)
@if ($block['type'] === 'button')
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 16px;">
<tr><td style="border:1px solid {{ $colors['primary'] }};border-radius:{{ $radius }};background-color:{{ $block['primary'] ? $colors['primary'] : $colors['surface'] }};">
<a href="{{ $block['url'] }}" style="display:inline-block;padding:12px 24px;{{ $font }}font-size:16px;line-height:20px;font-weight:600;text-decoration:none;color:{{ $block['primary'] ? $colors['on_primary'] : $colors['primary'] }};">{{ $block['label'] ?? __('storefront::texts.mail.open_link') }}</a>
</td></tr>
</table>
@if ($block['hint'])
<p style="margin:-8px 0 16px;font-size:13px;line-height:20px;color:{{ $colors['accent'] }};">{{ $block['hint'] }}</p>
@endif
@elseif ($block['type'] === 'list')
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px;">
@php($hasImages = array_intersect_key($images, array_flip($block['items'])) !== [])
@foreach ($block['items'] as $item)
<tr>@if ($hasImages)<td width="68" valign="top" style="width:68px;padding:10px 0;border-bottom:1px solid {{ $colors['border'] }};">@isset($images[$item])<img src="{{ $images[$item] }}" alt="" width="56" style="display:block;width:56px;height:auto;border:0;border-radius:{{ $radius }};">@endisset</td>@endif<td style="padding:10px 0;border-bottom:1px solid {{ $colors['border'] }};{{ $font }}font-size:16px;line-height:24px;color:#181816;word-break:break-word;">{{ $item }}</td></tr>
@endforeach
</table>
@else
<p style="margin:0 0 12px;word-break:break-word;{{ $block['type'] === 'small' ? 'font-size:13px;line-height:20px;color:'.$colors['accent'].';' : '' }}">@foreach ($block['segments'] as $segment)@if ($segment['url'])<a href="{{ $segment['url'] }}" style="color:inherit;">{{ $segment['text'] }}</a>@else{{ $segment['text'] }}@endif@endforeach</p>
@endif
@endforeach
</td></tr>
<tr><td align="center" style="padding:16px 24px 24px;border-top:1px solid {{ $colors['border'] }};{{ $font }}font-size:13px;line-height:20px;color:{{ $colors['accent'] }};">
<strong>{{ $store }}</strong>
@foreach ($contacts as $contact)
<br>{!! nl2br(e($contact)) !!}
@endforeach
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
