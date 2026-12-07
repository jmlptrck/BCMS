@use('App\Http\Controllers\ActivityController')

<dialog id="activity-drawer" aria-labelledby="activity-heading" data-url="{{ route('activities.index', absolute: false) }}" class="activity-drawer fixed inset-y-0 right-0 left-auto m-0 h-dvh max-h-none w-full max-w-[420px] overflow-hidden bg-slate-50 text-slate-900 shadow-2xl">
    <div class="flex h-full flex-col">
        <header class="flex shrink-0 items-center justify-between gap-3 bg-linear-to-r from-[#85001b] to-[#490018] px-5 py-4 text-white">
            <h2 id="activity-heading" class="text-lg font-semibold">Recent System Activities</h2>
            <button type="button" data-activity-close aria-label="Close activity log" class="grid size-9 shrink-0 place-items-center rounded-lg border border-white/25 hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-amber-100">
                <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="m6 6 12 12M18 6 6 18" stroke-linecap="round" stroke-width="1.8"/></svg>
            </button>
        </header>

        <form data-activity-filters class="shrink-0 space-y-3 border-b border-slate-200 bg-white px-5 py-4">
            <div>
                <label for="activity-search" class="mb-1 block text-xs font-semibold text-slate-700">Search activities</label>
                <input type="search" id="activity-search" name="search" maxlength="100" autofocus placeholder="Activity, case number, or user" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div class="min-w-0">
                    <label for="activity-type" class="mb-1 block text-xs font-semibold text-slate-700">Activity type</label>
                    <select id="activity-type" name="type" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-2 text-sm">
                        <option value="">All types</option>
                        @foreach(ActivityController::visibleTypes(auth()->user()) as $type => $label)
                            <option value="{{ $type }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-0">
                    <label for="activity-date" class="mb-1 block text-xs font-semibold text-slate-700">Date</label>
                    <input type="date" id="activity-date" name="date" class="w-full min-w-0 rounded-lg border border-slate-300 bg-white px-2 py-2 text-sm">
                </div>
            </div>
            <button type="submit" class="sr-only focus:not-sr-only focus:rounded-md focus:bg-slate-100 focus:px-3 focus:py-2">Apply filters</button>
        </form>

        <div data-activity-scroll class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 py-3" role="region" aria-label="Activity results" tabindex="0">
            <p data-activity-status role="status" class="p-2 text-sm text-slate-600" hidden></p>
            <div data-activity-list class="space-y-4"></div>
        </div>

        <footer class="flex shrink-0 items-center justify-between gap-3 border-t border-slate-200 bg-white px-5 py-3">
            <button type="button" data-activity-refresh class="inline-flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-brand hover:bg-rose-50">
                <svg class="size-4" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M20 11a8 8 0 0 0-14-5L3 9m0-5v5h5m-4 4a8 8 0 0 0 14 5l3-3m0 5v-5h-5" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"/></svg>
                Refresh
            </button>
            <button type="button" data-activity-more class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-brand hover:bg-rose-50 disabled:opacity-50" hidden>Load More</button>
        </footer>
    </div>

    <template data-activity-group>
        <section>
            <h3 class="mb-1 text-xs font-semibold tracking-wide text-slate-600"></h3>
            <ul class="divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white"></ul>
        </section>
    </template>
    <template data-activity-item>
        <li class="flex items-start gap-3 px-3 py-3">
            <span class="activity-event-icon grid size-8 shrink-0 place-items-center rounded-lg" aria-hidden="true">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"/></svg>
            </span>
            <div class="min-w-0 space-y-1 wrap-break-word">
                <p class="text-sm leading-snug font-semibold text-slate-900" data-description></p>
                <p class="text-xs text-slate-600">
                    <a class="mr-1 font-semibold text-brand underline decoration-rose-300 underline-offset-2 hover:decoration-current" hidden></a>
                    <span data-actor></span>
                </p>
                <p class="text-xs text-slate-600"><time></time><span data-relative-time></span></p>
            </div>
        </li>
    </template>
</dialog>
