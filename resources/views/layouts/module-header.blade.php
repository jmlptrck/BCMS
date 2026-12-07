<header class="dashboard-banner flex min-h-16 flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-2xl px-4 py-3 text-white sm:px-5 {{ $headerClass ?? '' }}">
    <div class="relative z-10 min-w-0">
        <div class="flex flex-wrap items-start gap-x-3 gap-y-1">
            <h1 class="wrap-anywhere text-xl leading-tight font-bold sm:text-2xl">{{ $title }}</h1>
            {{ $titleDetails ?? '' }}
        </div>
        @if(isset($description))
            <p class="mt-1 text-sm text-white/95">{{ $description }}</p>
        @endif
    </div>
    @if(($actions ?? null)?->isNotEmpty() || filled($actionUrl ?? null))
        <div class="relative z-10 flex min-w-0 flex-wrap items-center gap-2 sm:gap-3">
            @if(isset($actions))
                {{ $actions }}
            @else
                <a href="{{ $actionUrl }}" class="module-header-action">{{ $actionLabel }}</a>
            @endif
        </div>
    @endif
</header>
