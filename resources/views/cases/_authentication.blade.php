@if($reviewableUpdate)
    @php
        $isAuthenticated = in_array($authenticationDecision?->type, [\App\Models\CaseUpdate::AUTHENTICATED, \App\Models\CaseUpdate::COMPLAINT_ACCEPTED], true);
        $reviewableMessage = ! auth()->user()->hasRole('Administrator')
            && in_array($reviewableUpdate->type, ['document', 'document_export'], true)
            ? 'Document activity recorded.'
            : $reviewableUpdate->message;
        $reviewStatus = match (true) {
            $isAuthenticated => 'Authenticated',
            $authenticationDecision !== null => 'Returned for correction',
            default => 'Awaiting authentication',
        };
    @endphp
    <section id="case-authentication" aria-labelledby="case-authentication-title" class="scroll-mt-28 rounded-2xl border border-slate-200 border-l-4 bg-white px-4 py-3 shadow-sm sm:px-5 {{ $isAuthenticated ? 'border-l-emerald-600' : 'border-l-amber-500' }}">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 grow">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 id="case-authentication-title" class="text-sm font-semibold text-slate-900">Captain authentication</h2>
                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $isAuthenticated ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900' }}">{{ $reviewStatus }}</span>
                </div>
                @if($authenticationDecision)
                    <p class="mt-1.5 text-sm text-slate-600">{{ $authenticationDecision->user?->name ?? 'Former user' }} &middot; {{ $authenticationDecision->created_at?->format('M j, Y g:i A') }}</p>
                    @unless($isAuthenticated)
                        <p class="mt-1.5 whitespace-pre-wrap wrap-anywhere text-sm text-slate-800">{{ $authenticationDecision->message }}</p>
                    @endunless
                @else
                    <p class="mt-1.5 whitespace-pre-wrap wrap-anywhere text-sm text-slate-700">{{ $reviewableMessage }}</p>
                    <p class="mt-1 text-xs text-slate-600">{{ $reviewableUpdate->user?->name ?? 'Former user' }} &middot; {{ $reviewableUpdate->created_at?->format('M j, Y g:i A') }} &middot; <a href="#tab-history" class="font-semibold text-[#800000] underline">Case history</a></p>
                @endif
            </div>
            @if(!$authenticationDecision && auth()->user()->canAuthenticateCases())
                <form method="POST" action="{{ route('cases.authentication.store', $case) }}" data-confirm="Authenticate the saved changes for {{ $case->case_number }}?" data-confirm-label="Authenticate case changes">
                    @csrf
                    <input type="hidden" name="update_id" value="{{ $reviewableUpdate->id }}">
                    <input type="hidden" name="decision" value="authenticate">
                    <button type="submit" class="rounded-lg bg-[#800000] px-3 py-2 text-sm font-semibold text-white hover:bg-[#600000]">Authenticate case changes</button>
                </form>
            @endif
        </div>
        @foreach(['authentication', 'update_id', 'decision'] as $field)
            @error($field)<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
        @endforeach
        @if($authenticationDecision?->type === \App\Models\CaseUpdate::AUTHENTICATION_RETURNED && $caseIsClosed && auth()->user()->canAccess('manage_cases'))
            <form method="POST" action="{{ route('cases.authentication.correction', $case) }}" class="mt-3 max-w-xl space-y-2">
                @csrf
                <input type="hidden" name="update_id" value="{{ $reviewableUpdate->id }}">
                <label for="closed-case-correction" class="block text-sm font-medium text-slate-700">Correction note for the closed case</label>
                <textarea id="closed-case-correction" name="correction" required maxlength="2000" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">{{ old('correction') }}</textarea>
                @error('correction')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                <button type="submit" class="rounded-lg border border-[#800000]/30 px-3 py-2 text-sm font-semibold text-[#800000] hover:bg-red-50">Resubmit for authentication</button>
            </form>
        @endif
        @if(!$authenticationDecision && auth()->user()->canAuthenticateCases())
            <details class="mt-2" @if($errors->has('reason')) open @endif>
                <summary class="w-fit cursor-pointer rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Return for correction</summary>
                <form method="POST" action="{{ route('cases.authentication.store', $case) }}" class="mt-3 max-w-xl space-y-2">
                    @csrf
                    <input type="hidden" name="update_id" value="{{ $reviewableUpdate->id }}">
                    <input type="hidden" name="decision" value="return">
                    <label for="authentication-reason" class="block text-sm font-medium text-slate-700">What needs to be corrected?</label>
                    <textarea id="authentication-reason" name="reason" required maxlength="2000" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">{{ old('reason') }}</textarea>
                    @error('reason')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                    <button type="submit" class="rounded-lg border border-[#800000]/30 px-3 py-2 text-sm font-semibold text-[#800000] hover:bg-red-50">Return case</button>
                </form>
            </details>
        @endif
    </section>
@endif
