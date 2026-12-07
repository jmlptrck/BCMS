<dialog id="confirmation-dialog" closedby="any" aria-labelledby="confirmation-heading" aria-describedby="confirmation-message" class="confirmation-dialog fixed inset-0 m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-md overflow-y-auto rounded-2xl border border-slate-200 bg-white text-slate-900 shadow-2xl">
    <header class="dashboard-banner flex items-center gap-3 px-5 py-3.5 text-white">
        <span aria-hidden="true" class="grid size-8 shrink-0 place-items-center rounded-lg bg-white/10 text-amber-100">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" class="size-5">
                <path d="M12 8v4m0 4h.01M12 3l9 4v5c0 4.5-4 7.7-9 9-5-1.3-9-4.5-9-9V7l9-4Z" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </span>
        <h2 id="confirmation-heading" class="relative text-lg font-semibold">Confirm action</h2>
    </header>
    <p id="confirmation-message" class="wrap-anywhere px-5 py-5 text-sm leading-relaxed text-slate-700"></p>
    <form method="dialog" class="flex flex-wrap justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3.5">
        <button type="submit" value="cancel" autofocus class="min-h-10 rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">Cancel</button>
        <button type="submit" value="confirm" data-confirm-action class="primary-action min-h-10 rounded-lg px-4 py-2 text-sm font-semibold text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">Confirm</button>
    </form>
</dialog>
