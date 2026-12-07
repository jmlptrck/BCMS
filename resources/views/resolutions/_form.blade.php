@php($isEditing = isset($resolution))
@php($defaultOutcome = $isEditing ? ($resolution->successful_settlement ? '1' : '0') : ($selectedOutcome ?? '1'))
@php($selectedOutcome = old('successful_settlement', $defaultOutcome))

<div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    <form
        method="POST"
        action="{{ $isEditing ? route('resolutions.update', $resolution) : route('resolutions.store') }}"
        enctype="multipart/form-data"
        data-confirm="{{ $isEditing ? 'Save changes to this resolution?' : 'Record this resolution outcome?' }}"
        class="space-y-5"
    >
        @csrf
        @if($isEditing)
            @method('PUT')
        @endif

        <div data-resolution-form data-outcome="{{ $selectedOutcome }}">
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700" for="case-id">Case</label>
            @if($isEditing)
                <p id="case-id" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-700">
                    {{ $resolution->case?->case_number }} · {{ $resolution->case?->complainant_display_name ?? 'Complainant unavailable' }}
                </p>
            @else
                <select id="case-id" name="case_id" required @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('case_id'), 'border-slate-300' => ! $errors->has('case_id')])>
                    <option value="">Select case</option>
                    @foreach($cases as $caseOption)
                        @php($case = $caseOption['case'])
                        <option
                            value="{{ $case->id }}"
                            data-can-settle="{{ $caseOption['can_settle'] ? '1' : '0' }}"
                            data-can-be-unresolved="{{ $caseOption['can_be_unresolved'] ? '1' : '0' }}"
                            data-settlement-message="{{ $caseOption['settlement_message'] }}"
                            data-unresolved-message="{{ $caseOption['unresolved_message'] }}"
                            {{ old('case_id', $caseId) == $case->id ? 'selected' : '' }}
                        >
                            {{ $case->case_number }} - {{ $case->complainant_display_name ?? 'Complainant unavailable' }} · Current status: {{ $case->status }}
                        </option>
                    @endforeach
                </select>
            @endif
            @error('case_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        @if(! $isEditing)
            <p data-resolution-eligibility-message role="status" class="text-sm text-slate-600">
                A settlement is available only when the current case status permits transition to Settled.
            </p>
        @endif

        <div data-resolution-outcome="settled">
            <label class="mb-1 block text-sm font-medium text-slate-700" for="settlement-agreement">Settlement agreement</label>
            <textarea id="settlement-agreement" name="settlement_agreement" rows="3" @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('settlement_agreement'), 'border-slate-300' => ! $errors->has('settlement_agreement')])>{{ old('settlement_agreement', $isEditing ? $resolution->settlement_agreement : '') }}</textarea>
            @error('settlement_agreement')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700" for="final-resolution">Final resolution</label>
            <textarea id="final-resolution" name="final_resolution" rows="4" required @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('final_resolution'), 'border-slate-300' => ! $errors->has('final_resolution')])>{{ old('final_resolution', $isEditing ? $resolution->final_resolution : '') }}</textarea>
            @error('final_resolution')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700" for="settlement-date">Settlement or outcome date</label>
            <input id="settlement-date" type="date" name="settlement_date" value="{{ old('settlement_date', $isEditing ? $resolution->settlement_date?->format('Y-m-d') : '') }}" @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('settlement_date'), 'border-slate-300' => ! $errors->has('settlement_date')]) required>
            @error('settlement_date')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700" for="successful-settlement">Case outcome</label>
            @if($isEditing)
                <input type="hidden" name="successful_settlement" value="{{ $resolution->successful_settlement ? '1' : '0' }}">
                <p id="successful-settlement" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-700">
                    {{ $resolution->successful_settlement ? 'Resolved — settlement reached' : 'Unresolved — no settlement reached' }}. The recorded outcome type cannot be changed here.
                </p>
            @else
                <select id="successful-settlement" name="successful_settlement" required @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('successful_settlement'), 'border-slate-300' => ! $errors->has('successful_settlement')])>
                    <option value="1" {{ $selectedOutcome == '1' ? 'selected' : '' }}>Resolved — settlement reached</option>
                    <option value="0" {{ $selectedOutcome == '0' ? 'selected' : '' }}>Unresolved — no settlement reached</option>
                </select>
            @endif
            @error('successful_settlement')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>

        <div data-resolution-outcome="unresolved">
            <label class="mb-1 block text-sm font-medium text-slate-700" for="referral-details">Referral details</label>
            <textarea id="referral-details" name="referral_details" rows="3" @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('referral_details'), 'border-slate-300' => ! $errors->has('referral_details')])>{{ old('referral_details', $isEditing ? $resolution->referral_details : '') }}</textarea>
            @error('referral_details')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>

        <div data-resolution-outcome="unresolved">
            <label class="mb-1 block text-sm font-medium text-slate-700" for="unresolved-reason">Unresolved reason</label>
            <textarea id="unresolved-reason" name="unresolved_reason" rows="3" @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('unresolved_reason'), 'border-slate-300' => ! $errors->has('unresolved_reason')])>{{ old('unresolved_reason', $isEditing ? $resolution->unresolved_reason : '') }}</textarea>
            @error('unresolved_reason')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700" for="remarks">Remarks</label>
            <textarea id="remarks" name="remarks" rows="3" @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('remarks'), 'border-slate-300' => ! $errors->has('remarks')])>{{ old('remarks', $isEditing ? $resolution->remarks : '') }}</textarea>
            @error('remarks')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700" for="signed-document">Signed document</label>
            @if($isEditing && $resolution->signed_document_path)
                <p class="mb-2 text-sm text-slate-500">A document is already attached. Select a new file to replace it.</p>
            @endif
            <input id="signed-document" type="file" name="signed_document" @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('signed_document'), 'border-slate-300' => ! $errors->has('signed_document')])>
            @error('signed_document')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>

        <button type="submit" class="rounded-xl bg-[#800000] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#600000] disabled:cursor-not-allowed disabled:opacity-60">
            {{ $isEditing ? 'Save resolution changes' : 'Save resolution' }}
        </button>
        </div>
    </form>
</div>
