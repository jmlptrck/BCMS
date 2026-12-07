<div class="space-y-5">
    <h2 class="font-semibold text-slate-900">Case documents</h2>
    <p class="text-sm text-slate-600">Choose the document, confirm its details, and select its Prepare button. The next page displays the saved template with print and PDF options.</p>
    @if(auth()->user()->canAccess('manage_document_templates'))
        <a href="{{ route('settings.document-templates.index') }}" class="inline-flex rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Edit and preview template wording</a>
    @endif
    @if(! $documentOfficialConfigured)
        <section role="alert" class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950">
            <h3 class="font-semibold">Setup required before preparing documents</h3>
            <p class="mt-1">Enter the authorized official name and title in <strong>Settings → Document settings</strong> before preparing the template. If Settings is not available to your account, ask an Administrator to provide the actual official details.</p>
            @if(auth()->user()->canAccess('manage_settings') || auth()->user()->canManageCertificates())
                <a href="{{ route('settings.index') }}" class="mt-2 inline-flex font-semibold text-[#800000] underline">Open document settings</a>
            @endif
        </section>
    @endif
    @if($errors->has('document') || $errors->has('type') || $errors->has('prepared_date') || $errors->has('hearing_id') || $errors->has('party_id') || $errors->has('service_id') || $errors->has('document_language') || $errors->has('document_language_confirmed') || $errors->has('settlement_attestor_role') || $errors->has('settlement_attestor_name'))
        <div role="alert" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <h3 class="font-semibold">The document was not prepared</h3>
            <ul class="mt-1 list-inside list-disc">
                @foreach(['document', 'type', 'prepared_date', 'hearing_id', 'party_id', 'service_id', 'document_language', 'document_language_confirmed', 'settlement_attestor_role', 'settlement_attestor_name'] as $field)
                    @foreach($errors->get($field) as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                @endforeach
            </ul>
        </div>
    @endif
    @foreach(\App\Services\CaseDocumentService::TYPES as $type => $label)
    @php
        $permission = \App\Services\CaseDocumentService::permissionForType($type);
        $canManageDocument = auth()->user()->canAccess($permission);
        $documents = $case->documents->where('type', $type)->sortByDesc('revision');
        $canViewDocumentRevisions = auth()->user()->hasRole('Administrator');
        if (! $canViewDocumentRevisions) {
            $documents = $documents->unique(fn ($item) => $item->revisionSeriesKey());
        }
        $available = match($type) { 'notice', 'summons' => $case->mediationSessions->where('status', '!=', 'Cancelled')->isNotEmpty(), 'return' => $serviceAttempts->isNotEmpty(), 'settlement' => $case->resolution?->successful_settlement && filled($case->resolution?->settlement_agreement), default => true };
        $selectedHearing = $case->mediationSessions->firstWhere('id', request()->integer('hearing_id'));
        $selectedRespondent = $case->parties->where('active', true)->where('role', 'respondent')->firstWhere('id', request()->integer('party_id'));
        $autoPrepareSummons = $type === 'summons'
            && request('document') === 'summons'
            && $selectedHearing
            && $selectedRespondent;
    @endphp
    <section id="prepare-{{ $type }}" @if(request('document') === $type) data-workflow-focus @endif @class(['scroll-mt-28 rounded-xl border border-l-4 p-4 shadow-sm', 'border-blue-200 border-l-blue-600 bg-blue-50' => request('document') === $type, 'border-teal-100 border-l-teal-600 bg-teal-50/40' => request('document') !== $type])>
        <h3 class="font-semibold">{{ $label }} <span class="text-sm font-normal text-slate-500">{{ $documents->first()?->status ?? ($available ? 'Not yet prepared' : 'Not yet available') }}</span></h3>
        @if($type === 'summons' && request('document') === 'summons' && $available)
            <p class="mt-2 rounded-lg border border-blue-200 bg-white/80 p-3 text-sm text-slate-700">The summons will use the saved complaint, hearing schedule, respondent, and official details. Generate the preview, then save it as a PDF and print it.</p>
        @endif
        @if($canManageDocument || auth()->user()->canAuthenticateCases())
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
            @if(in_array($type, ['notice', 'summons'], true))
            <label class="text-sm">Hearing<select name="hearing_id" required class="mt-1 block rounded-lg border border-slate-300 p-2">
                @foreach($case->mediationSessions->where('status', '!=', 'Cancelled') as $hearing)<option value="{{ $hearing->id }}" @selected(request('document') === $type && request()->integer('hearing_id') === $hearing->id)>{{ $hearing->scheduled_at->format('M j, Y g:i A') }} · {{ $hearing->status }}</option>@endforeach
            </select></label>
            @endif
            @if($type === 'summons')
            <label class="text-sm">Respondent<select name="party_id" required class="mt-1 block rounded-lg border border-slate-300 p-2">
                @foreach($case->parties->where('role', 'respondent')->where('active', true) as $party)<option value="{{ $party->id }}" @selected(request('document') === $type && request()->integer('party_id') === $party->id)>{{ $party->full_name }}</option>@endforeach
            </select></label>
            @endif
            @if($type === 'return')
            <label class="text-sm">Recorded attempt<select name="service_id" required class="mt-1 block rounded-lg border border-slate-300 p-2">
                @foreach($serviceAttempts as $attempt)<option value="{{ $attempt->id }}">#{{ $attempt->id }} · {{ $case->parties->firstWhere('id', $attempt->party_id)?->full_name }} · {{ $attempt->status }} · {{ $attempt->attempted_at }}</option>@endforeach
            </select></label>
            @endif
            @endif
            <div class="grid w-full gap-3 rounded-lg border border-slate-200 bg-white/80 p-3 md:grid-cols-2">
                <label class="text-sm">Document language
                    <select name="document_language" required class="mt-1 block w-full rounded-lg border border-slate-300 p-2">
                        <option value="">Choose a language</option>
                        <option value="fil" @selected(old('document_language') === 'fil')>Filipino</option>
                        <option value="en" @selected(old('document_language') === 'en')>English</option>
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
            <button class="rounded-lg bg-[#800000] px-4 py-2 text-sm font-semibold text-white">{{ $autoPrepareSummons ? 'Generate and preview summons' : ($type === 'summons' ? 'Prepare summons' : 'Prepare '.($documents->isEmpty() || ! $canViewDocumentRevisions ? 'document' : 'new revision')) }}</button>
        </form>
        @elseif(! $available)
        <p class="mt-2 text-sm text-slate-500">{{ match($type) { 'notice', 'summons' => 'Schedule a hearing first.', 'return' => 'Record a summons service attempt first.', 'settlement' => 'Record actual settlement terms in the authorized resolution workflow first.', default => '' } }}</p>
        @endif
        @endif
    </section>
    @endforeach
    <section class="rounded-xl border border-slate-200 p-4"><h3 class="font-semibold">Certificate to File Action</h3>
        <p class="mt-2 text-sm">Use <a href="#tab-referral" class="text-[#800000] underline">Referral &amp; CFA</a> for eligibility review, approval, issuance, and existing certificate history.</p>
        @if(auth()->user()->canManageCertificates())
            @foreach($case->certificates as $certificate)<p class="mt-2 text-sm"><a href="{{ route('cases.certificates.show', [$case, $certificate]) }}" class="text-[#800000] underline">CFA #{{ $certificate->id }}</a> · {{ $certificate->status }}</p>@endforeach
        @endif
    </section>
</div>
