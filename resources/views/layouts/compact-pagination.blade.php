<nav aria-label="{{ $navigationLabel }}" class="flex items-center justify-end gap-1 px-3 py-2 text-xs text-slate-600">
    <span class="mr-2 whitespace-nowrap">{{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} of {{ $paginator->total() }}</span>
    @foreach([
        ['First page', '«', $paginator->url(1), $paginator->onFirstPage()],
        ['Previous page', '‹', $paginator->previousPageUrl(), $paginator->onFirstPage()],
    ] as [$title, $symbol, $url, $disabled])
        @if($disabled)
            <span title="{{ $title }}" aria-label="{{ $title }}" aria-disabled="true" class="inline-flex h-7 w-7 items-center justify-center rounded border border-slate-200 text-base text-slate-300">{{ $symbol }}</span>
        @else
            <a href="{{ $url }}" title="{{ $title }}" aria-label="{{ $title }}" class="inline-flex h-7 w-7 items-center justify-center rounded border border-slate-300 text-base hover:border-[#800000] hover:text-[#800000]">{{ $symbol }}</a>
        @endif
    @endforeach
    <span aria-current="page" class="inline-flex h-7 min-w-10 items-center justify-center rounded bg-[#800000] px-2 font-semibold text-white">{{ $paginator->currentPage() }}/{{ $paginator->lastPage() }}</span>
    @foreach([
        ['Next page', '›', $paginator->nextPageUrl(), ! $paginator->hasMorePages()],
        ['Last page', '»', $paginator->url($paginator->lastPage()), ! $paginator->hasMorePages()],
    ] as [$title, $symbol, $url, $disabled])
        @if($disabled)
            <span title="{{ $title }}" aria-label="{{ $title }}" aria-disabled="true" class="inline-flex h-7 w-7 items-center justify-center rounded border border-slate-200 text-base text-slate-300">{{ $symbol }}</span>
        @else
            <a href="{{ $url }}" title="{{ $title }}" aria-label="{{ $title }}" class="inline-flex h-7 w-7 items-center justify-center rounded border border-slate-300 text-base hover:border-[#800000] hover:text-[#800000]">{{ $symbol }}</a>
        @endif
    @endforeach
</nav>
