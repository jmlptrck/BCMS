<div class="space-y-3" data-document-workspace>
    <h2 class="font-semibold text-slate-900">Case documents</h2>
    <p class="text-sm text-slate-600">Draft previews update automatically from recorded case information. Formal preparation and issuance retain their existing requirements.</p>
    @if(! $documentOfficialConfigured)
        <section role="alert" class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950">
            <h3 class="font-semibold">Setup required before preparing documents</h3>
            <p class="mt-1">Enter the authorized official name and title in <strong>Settings → Document settings</strong> before preparing the template. If Settings is not available to your account, ask an Administrator to provide the actual official details.</p>
            @if(auth()->user()->canAccess('manage_settings') || auth()->user()->canManageCertificates())
                <a href="{{ route('settings.index') }}" class="mt-2 inline-flex font-semibold text-[#800000] underline">Open document settings</a>
            @endif
        </section>
    @endif
    @php
        $documentTypes = \App\Services\CaseDocumentService::TYPES;
        $requestedDocument = request('document');
        $orderedDocumentTypes = is_string($requestedDocument) && isset($documentTypes[$requestedDocument])
            ? [$requestedDocument => $documentTypes[$requestedDocument]] + array_diff_key($documentTypes, [$requestedDocument => true])
            : $documentTypes;
    @endphp
    @if($errors->has('document') || $errors->has('type') || $errors->has('prepared_date') || $errors->has('hearing_id') || $errors->has('party_id') || $errors->has('service_id') || $errors->has('document_language') || $errors->has('document_language_confirmed') || $errors->has('settlement_attestor_role') || $errors->has('settlement_attestor_name') || $errors->has('pangkat_chairperson_name'))
        <div role="alert" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <h3 class="font-semibold">The document was not prepared</h3>
            <ul class="mt-1 list-inside list-disc">
                @foreach(['document', 'type', 'prepared_date', 'hearing_id', 'party_id', 'service_id', 'document_language', 'document_language_confirmed', 'settlement_attestor_role', 'settlement_attestor_name', 'pangkat_chairperson_name'] as $field)
                    @foreach($errors->get($field) as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                @endforeach
            </ul>
        </div>
    @endif
    <div class="grid auto-rows-fr grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4" data-document-grid>
    @foreach($orderedDocumentTypes as $type => $label)
    @php
        $permission = \App\Services\CaseDocumentService::permissionForType($type);
        $canManageDocument = auth()->user()->canAccess($permission);
        $documents = $case->documents->where('type', $type)->sortByDesc('revision');
        $canViewDocumentRevisions = auth()->user()->hasRole('Administrator');
        if (! $canViewDocumentRevisions) {
            $documents = $documents->unique(fn ($item) => $item->revisionSeriesKey());
        }
        $available = match($type) {
            'notice', 'summons' => $case->mediationSessions->where('status', '!=', 'Cancelled')->isNotEmpty(),
            'conciliation_notice' => $case->mediationSessions->where('hearing_type', 'Conciliation')->whereNotIn('status', ['Cancelled', 'Postponed', 'No-show', 'Completed'])->isNotEmpty(),
            'return' => $case->mediationSessions->where('status', '!=', 'Cancelled')->isNotEmpty(),
            'settlement' => $case->resolution?->successful_settlement && filled($case->resolution?->settlement_agreement),
            default => true,
        };
        $eligibleHearings = $type === 'conciliation_notice'
            ? $case->mediationSessions->where('hearing_type', 'Conciliation')->whereNotIn('status', ['Cancelled', 'Postponed', 'No-show', 'Completed'])
            : $case->mediationSessions->where('status', '!=', 'Cancelled');
        $selectedHearing = $eligibleHearings->firstWhere('id', request()->integer('hearing_id'));
        $selectedRespondent = $case->parties->where('active', true)->where('role', 'respondent')->firstWhere('id', request()->integer('party_id'));
        $autoPrepareSummons = $type === 'summons'
            && request('document') === 'summons'
            && $selectedHearing
            && $selectedRespondent;
    @endphp
    <article class="flex min-w-0 flex-col rounded-xl border border-slate-200 bg-white p-3 shadow-sm" data-document-card>
        <div class="flex items-start gap-2"><span class="text-[#800000]" aria-hidden="true">&#128196;</span><h3 class="min-w-0 flex-1 text-sm font-semibold break-words">{{ $label }}</h3></div>
        <p class="mt-2 text-xs text-slate-500">{{ match($type) { 'reklamo' => 'Complaint', 'notice' => 'KP Form 8', 'conciliation_notice' => 'KP Form 12', 'summons' => 'Summons and service', 'return' => 'Summons and service', default => 'Settlement and resolution' } }}</p>
        <p class="mt-2 text-xs font-medium text-[#800000]">{{ $documents->first()?->status ?? ($available ? 'Auto-filled Draft' : 'Awaiting Information') }}</p>
        @php
            $draftInstances = app(\App\Services\CaseDocumentDrafts::class)->instances($case, $type);
        @endphp
        <div class="mt-2 text-xs text-slate-500">{{ $draftInstances[array_key_last($draftInstances)]['label'] }}</div>
        <div class="mt-auto flex flex-wrap gap-2 pt-4">
            <button type="button" class="rounded-lg border border-[#800000]/20 px-2 py-1 text-xs font-semibold text-[#800000]" data-draft-preview data-draft-title="{{ $label }}" data-draft-urls="{{ json_encode(collect($draftInstances)->map(fn ($instance) => ["label" => $instance["label"], "url" => route("cases.documents.draft", [$case, "type" => $type, ...array_diff_key($instance, ["label" => true])])])) }}">Preview draft</button>
            @if($documents->first())<a class="rounded-lg border border-slate-200 px-2 py-1 text-xs font-semibold" href="{{ route('cases.documents.show', [$case, $documents->first()]) }}">Open saved</a>@endif
            <button type="button" class="rounded-lg bg-[#800000] px-2 py-1 text-xs font-semibold text-white" data-document-dialog="prepare-{{ $type }}">{{ $canManageDocument && $available ? 'Prepare / history' : 'Details / history' }}</button>
        </div>
        <dialog id="prepare-{{ $type }}" class="m-auto max-h-[85vh] w-[min(46rem,95vw)] overflow-y-auto rounded-xl border border-slate-200 bg-white p-5 shadow-xl backdrop:bg-slate-900/40">
            <div class="mb-3 flex items-center justify-between gap-3"><h3 class="font-semibold">{{ $label }}</h3><button type="button" data-document-close class="rounded-lg border px-3 py-1 text-sm">Close</button></div>
        @if($type === 'summons' && request('document') === 'summons' && $available)
            <p class="mt-2 rounded-lg border border-blue-200 bg-white/80 p-3 text-sm text-slate-700">Preparing the summons also prepares an Officer's Return for this respondent and hearing. You can preview and print either form or both together.</p>
        @endif
        @if($type === 'conciliation_notice')
            <p class="mt-2 text-sm text-slate-600">KP Form 12 for both parties. Choose the scheduled conciliation hearing and enter the actual Pangkat chairperson’s name.</p>
        @endif
        @if($canManageDocument || auth()->user()->canAccess('manage_cases'))
        <ul class="mt-2 space-y-2 text-sm">
            @foreach($documents as $item)
            <li><a class="font-medium text-[#800000] underline" href="{{ route('cases.documents.show', [$case, $item]) }}">Preview {{ $canViewDocumentRevisions ? 'revision '.$item->revision : 'current document' }}</a> · {{ $item->status }} · {{ $item->created_at->format('M j, Y g:i A') }} @if($item->snapshot['recipient']) · {{ $item->snapshot['recipient'] }} @endif @if($item->snapshot['hearing_at']) · Hearing: {{ $item->snapshot['hearing_at'] }} @endif</li>
            @endforeach
        </ul>
        @endif
        @if($canManageDocument)
        @if($available && $documentOfficialConfigured && ! $case->closed_at && $case->status !== 'Closed' && ! $case->archived_at)
        <form method="POST" action="{{ route('cases.documents.store', $case) }}" class="mt-3 flex flex-wrap items-end gap-3">
            @csrf<input type="hidden" name="type" value="{{ $type }}">
            @if(request()->boolean('return_to_calendar'))
                <input type="hidden" name="return_to_calendar" value="1">
                <input type="hidden" name="calendar_year" value="{{ request('calendar_year') }}">
                <input type="hidden" name="calendar_month" value="{{ request('calendar_month') }}">
                <input type="hidden" name="calendar_date" value="{{ request('calendar_date') }}">
                <input type="hidden" name="calendar_search" value="{{ request('calendar_search') }}">
                <input type="hidden" name="calendar_filter" value="{{ request('calendar_filter') }}">
            @endif
            @if($autoPrepareSummons)
                <input type="hidden" name="prepared_date" value="{{ now()->toDateString() }}">
                <input type="hidden" name="hearing_id" value="{{ $selectedHearing->id }}">
                <input type="hidden" name="party_id" value="{{ $selectedRespondent->id }}">
                <p class="w-full text-sm text-slate-700"><strong>Hearing:</strong> {{ $selectedHearing->scheduled_at->format('M j, Y g:i A') }} · <strong>Respondent:</strong> {{ $selectedRespondent->full_name }}</p>
            @else
            <label class="text-sm">Preparation date<input type="date" name="prepared_date" value="{{ now()->toDateString() }}" required class="mt-1 block rounded-lg border border-slate-300 p-2"></label>
            @if(in_array($type, ['notice', 'summons', 'conciliation_notice', 'return'], true))
            <label class="text-sm">Hearing<select name="hearing_id" required class="mt-1 block rounded-lg border border-slate-300 p-2">
                @foreach($eligibleHearings as $hearing)<option value="{{ $hearing->id }}" @selected(request('document') === $type && request()->integer('hearing_id') === $hearing->id)>{{ $hearing->scheduled_at->format('M j, Y g:i A') }} · {{ $hearing->status }}</option>@endforeach
            </select></label>
            @endif
            @if($type === 'conciliation_notice')
            <label class="text-sm">Pangkat Chairperson’s full name<input type="text" name="pangkat_chairperson_name" value="{{ old('pangkat_chairperson_name') }}" required maxlength="255" class="mt-1 block rounded-lg border border-slate-300 p-2"></label>
            @endif
            @if(in_array($type, ['summons', 'return'], true))
            <label class="text-sm">Respondent<select name="party_id" required class="mt-1 block rounded-lg border border-slate-300 p-2">
                @foreach($case->parties->where('role', 'respondent')->where('active', true) as $party)<option value="{{ $party->id }}" @selected(request('document') === $type && request()->integer('party_id') === $party->id)>{{ $party->full_name }}</option>@endforeach
            </select></label>
            @endif
            @if($type === 'return')
            <label class="text-sm">Recorded attempt (optional)<select name="service_id" class="mt-1 block rounded-lg border border-slate-300 p-2">
                <option value="">Blank service details</option>
                @foreach($serviceAttempts as $attempt)<option value="{{ $attempt->id }}">#{{ $attempt->id }} · {{ $case->parties->firstWhere('id', $attempt->party_id)?->full_name }} · {{ $attempt->status }} · {{ $attempt->attempted_at }}</option>@endforeach
            </select></label>
            @endif
            @endif
            <div class="grid w-full gap-3 rounded-lg border border-slate-200 bg-white/80 p-3 md:grid-cols-2">
                <label class="text-sm">Document language
                    <select name="document_language" required class="mt-1 block w-full rounded-lg border border-slate-300 p-2">
                        <option value="">Choose a language</option>
                        @foreach(config('case_document_templates.languages', []) as $languageCode => $languageLabel)
                            <option value="{{ $languageCode }}" @selected(old('document_language') === $languageCode)>{{ $languageLabel }}</option>
                        @endforeach
                    </select>
                </label>
                <p class="self-end text-sm text-slate-600">This changes the printed form wording only; saved case details and free-text entries are not translated.</p>
                <label class="text-sm md:col-span-2"><input type="checkbox" name="document_language_confirmed" value="1" @checked(old('document_language_confirmed')) required> I confirm the selected language is understood by the document’s recipients and saved free-text is already in that language.</label>
            </div>
            @if($type === 'settlement')
            <div class="grid w-full gap-3 rounded-lg border border-slate-200 bg-white/80 p-3 md:grid-cols-2">
                <label class="text-sm">Attesting chair
                    <select name="settlement_attestor_role" required class="mt-1 block w-full rounded-lg border border-slate-300 p-2">
                        <option value="">Choose the chairperson</option>
                        <option value="lupon_chairperson" @selected(old('settlement_attestor_role') === 'lupon_chairperson')>Lupon Chairperson</option>
                        <option value="pangkat_chairperson" @selected(old('settlement_attestor_role') === 'pangkat_chairperson')>Pangkat Chairperson</option>
                    </select>
                </label>
                <label class="text-sm md:col-span-2">Attesting chairperson’s full name
                    <input type="text" name="settlement_attestor_name" value="{{ old('settlement_attestor_name') }}" required maxlength="255" class="mt-1 block w-full rounded-lg border border-slate-300 p-2">
                </label>
                <p class="text-sm text-slate-600 md:col-span-2">Select the chairperson who will actually attest to this agreement.</p>
            </div>
            @endif
            <button class="rounded-lg bg-[#800000] px-4 py-2 text-sm font-semibold text-white">{{ $autoPrepareSummons ? 'Generate and preview summons' : ($type === 'summons' ? 'Prepare summons' : ($type === 'conciliation_notice' ? 'Prepare conciliation notice' : 'Prepare '.($documents->isEmpty() || ! $canViewDocumentRevisions ? 'document' : 'new revision'))) }}</button>
        </form>
        @elseif(! $available)
        <p class="mt-2 text-sm text-slate-500">{{ match($type) { 'notice', 'summons' => 'Schedule a hearing first.', 'conciliation_notice' => 'Schedule an upcoming conciliation hearing first.', 'return' => 'Schedule a hearing first.', 'settlement' => 'Record actual settlement terms in the authorized resolution workflow first.', default => '' } }}</p>
        @endif
        @endif
    </dialog>
    </article>
    @endforeach
    @foreach(\App\Services\CfaEligibilityService::TYPES as $certificateType => $certificateLabel)
        @php
            $savedCertificate = $case->certificates->first(fn ($certificate) => (json_decode((string) $certificate->template_snapshot, true)['certificate_type'] ?? 'unsuccessful_conciliation') === $certificateType);
        @endphp
        <article class="flex min-w-0 flex-col rounded-xl border border-slate-200 bg-white p-3 shadow-sm" data-document-card>
            <h3 class="text-sm font-semibold break-words"><span aria-hidden="true" class="text-[#800000]">&#128196;</span> {{ $certificateLabel }}</h3>
            <p class="mt-2 text-xs text-slate-500">Certificate to File Action</p>
            <p class="mt-2 text-xs font-medium text-[#800000]">{{ $savedCertificate?->status ?? 'Auto-filled Draft' }} | Subject to eligibility review</p>
            <div class="mt-auto flex flex-wrap gap-2 pt-4"><button type="button" class="rounded-lg border border-[#800000]/20 px-2 py-1 text-xs font-semibold text-[#800000]" data-draft-preview data-draft-title="{{ $certificateLabel }}" data-draft-urls="{{ json_encode([["label" => "Current case information", "url" => route("cases.documents.draft", [$case, "type" => $certificateType])]]) }}">Preview draft</button>@if($savedCertificate && auth()->user()->canManageCertificates())<a href="{{ route('cases.certificates.show', [$case, $savedCertificate]) }}" class="rounded-lg border border-slate-200 px-2 py-1 text-xs font-semibold">Open saved</a>@endif<a href="#tab-referral" class="rounded-lg bg-[#800000] px-2 py-1 text-xs font-semibold text-white">Review / history</a></div>
        </article>
    @endforeach
    </div>
    <section class="rounded-xl border border-slate-200 p-3"><h3 class="text-sm font-semibold">Certificate to File Action history</h3>
        <p class="mt-2 text-sm">Use <a href="#tab-referral" class="text-[#800000] underline">Referral &amp; CFA</a> for eligibility review, approval, issuance, and existing certificate history.</p>
        @if(auth()->user()->canManageCertificates())
            @foreach($case->certificates as $certificate)<p class="mt-2 text-sm"><a href="{{ route('cases.certificates.show', [$case, $certificate]) }}" class="text-[#800000] underline">CFA #{{ $certificate->id }}</a> · {{ $certificate->status }}</p>@endforeach
        @endif
    </section>
    <dialog data-draft-dialog class="m-auto h-[90vh] w-[min(70rem,96vw)] rounded-xl bg-white p-3 shadow-xl backdrop:bg-slate-900/40">
        <div class="flex flex-wrap items-center gap-2 pb-3"><h3 data-draft-heading class="mr-auto text-sm font-semibold">Draft preview</h3><label class="text-xs">Instance<select data-draft-instance class="ml-1 max-w-72 text-xs"></select></label><label class="text-xs">Language<select data-draft-language class="ml-1 text-xs"><option value="en">English</option><option value="ceb">Cebuano</option></select></label><button type="button" data-draft-print class="rounded-lg bg-[#800000] px-3 py-1 text-xs font-semibold text-white">Print draft</button><button type="button" data-document-close class="rounded-lg border px-3 py-1 text-xs">Close</button></div>
        <iframe data-draft-frame title="Auto-filled document draft" class="h-[calc(100%_-_4rem)] min-h-96 w-full border border-slate-200" sandbox="allow-same-origin allow-modals"></iframe>
    </dialog>
</div>
