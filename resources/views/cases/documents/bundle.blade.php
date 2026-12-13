<!doctype html><html><head><meta charset="utf-8"><style>@page { size: {{ $documents[0]->snapshot['paper'] === 'Folio' ? '215.9mm 330.2mm' : $documents[0]->snapshot['paper'] }}; margin:20mm 18mm; } .bundle-page { break-after:page; } .bundle-page:last-child { break-after:auto; }</style></head><body>
@foreach($documents as $item)
@php
    preg_match('/<style>(.*?)<\/style>/s', $item->html, $styles);
    $style = preg_replace('/@page\s*\{[^}]*\}/', '', $styles[1] ?? '');
    $paper = $item->snapshot['paper'] === 'Folio' ? '215.9mm 330.2mm' : $item->snapshot['paper'];
    $font = in_array($item->type, ['summons', 'return', 'conciliation_notice'], true) ? 'Times New Roman, serif' : 'Arial, sans-serif';
    preg_match('/<main[^>]*>(.*?)<\/main>/s', $item->html, $body);
@endphp
<section class="bundle-page bundle-page-{{ $item->id }}" style="font:11pt {{ $font }};line-height:1.35"><style>{!! $style !!} @page document{{ $item->id }} { size: {{ $paper }}; margin:20mm 18mm; } .bundle-page-{{ $item->id }} { page: document{{ $item->id }}; }</style><main class="paper {{ $item->type }}">{!! $body[1] ?? '' !!}</main></section>
@endforeach
</body></html>
