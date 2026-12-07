@php
    $palette = ['Red' => '#DC2626', 'Maroon' => '#800020', 'Orange' => '#EA580C', 'Amber' => '#D97706', 'Green' => '#16A34A', 'Teal' => '#0D9488', 'Blue' => '#2563EB', 'Sky Blue' => '#0284C7', 'Indigo' => '#4F46E5', 'Purple' => '#9333EA', 'Pink' => '#DB2777', 'Slate' => '#64748B'];
@endphp
<div data-label-palette class="space-y-2">
    <span class="block text-xs font-semibold text-slate-700">Label color</span>
    <div class="flex flex-wrap gap-2" role="group" aria-label="Default label colors">
        @foreach($palette as $name => $color)
            <button type="button" data-label-color="{{ $color }}" aria-label="{{ $name }}" aria-pressed="false" title="{{ $name }}" class="label-swatch" style="background-color: {{ $color }}"><span aria-hidden="true">✓</span></button>
        @endforeach
    </div>
    <label class="flex items-center gap-2 text-xs text-slate-700">Custom color <input type="color" name="color" value="{{ $colorValue }}" class="h-8 w-12 rounded border border-slate-300"></label>
    <p class="text-xs text-slate-500">Preview: <span data-label-preview class="inline-flex items-center gap-1 rounded-full px-2 py-1 font-semibold text-slate-900"><span data-label-preview-dot class="h-2 w-2 rounded-full"></span><span data-label-preview-name>Label name</span></span></p>
</div>
