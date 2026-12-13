@extends('layouts.app')

@section('content')
<div class="space-y-4">
    @include('layouts.module-header', ['title' => 'System settings'])

    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <form method="POST" action="{{ route('settings.store') }}" class="grid gap-6 md:grid-cols-2">
            @csrf
            <div class="md:col-span-2">
                <label for="kp-non-working-days" class="mb-1 block text-sm font-medium text-slate-700">Holidays and local office closures for KP reminders</label>
                <textarea id="kp-non-working-days" name="kp_non_working_days" rows="2" maxlength="4000" class="w-full rounded-xl border border-slate-300 px-3 py-2">{{ old('kp_non_working_days', $settings->firstWhere('key', 'kp_non_working_days')?->value) }}</textarea>
                <p class="text-xs text-slate-600">Enter one YYYY-MM-DD date per line. Weekends are already excluded.</p>
                @error('kp_non_working_days')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Barangay name</label>
                <input name="barangay_name" value="{{ old('barangay_name', $systemSettings['name']) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Barangay contact</label>
                <input name="barangay_contact" value="{{ old('barangay_contact', $systemSettings['contact']) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5">
            </div>
            <div class="md:col-span-2">
                <label class="mb-1 block text-sm font-medium text-slate-700">Barangay address</label>
                <input name="barangay_address" value="{{ old('barangay_address', $systemSettings['address']) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5">
            </div>
            <div class="md:col-span-2">
                <label class="mb-1 block text-sm font-medium text-slate-700">Barangay email</label>
                <input name="barangay_email" type="email" value="{{ old('barangay_email', $systemSettings['email']) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5">
            </div>
            <fieldset class="grid gap-4 rounded-xl border border-slate-200 p-4 md:col-span-2">
                <legend class="px-2 font-semibold">Certificate to File Action forms</legend>
                <p class="text-sm leading-5 text-slate-600">These templates follow the supplied KP Form Nos. 20, 20-A, and 20-B references. Confirm the wording and the barangay details before approving. Case names, case number, location, and date fill automatically; the repudiation details on Form 20 remain blank for completion.</p>
                @if(! $cfaFormsApproved)
                    <p class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">The CFA forms are not approved for issuance. Review all three templates, then confirm the barangay has approved their wording.</p>
                @endif
                @foreach(\App\Services\CfaEligibilityService::TYPES as $type => $label)
                    @php($templateField = 'cfa_template_'.$type)
                    <label for="{{ $templateField }}" class="block text-sm font-medium text-slate-700">{{ $label }}
                        <textarea id="{{ $templateField }}" name="{{ $templateField }}" rows="16" maxlength="30000" class="mt-1.5 w-full rounded-xl border border-slate-300 px-3 py-2.5 font-mono text-xs leading-5 @error($templateField) border-red-500 @enderror">{{ old($templateField, $cfaTemplates[$type]) }}</textarea>
                        @error($templateField)<span class="mt-1 block text-sm text-red-700">{{ $message }}</span>@enderror
                    </label>
                @endforeach
            </fieldset>
            <div class="md:col-span-2">
                <label for="cfa-authorized-signatories" class="mb-1 block text-sm font-medium text-slate-700">Authorized signatory details</label>
                <p class="mb-2 text-sm text-slate-600">Enter the names and titles approved by the barangay. Leave blank if not yet confirmed; this system does not prescribe signatories.</p>
                <textarea id="cfa-authorized-signatories" name="cfa_authorized_signatories" rows="3" maxlength="2000" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 @error('cfa_authorized_signatories') border-red-500 @enderror">{{ old('cfa_authorized_signatories', $cfaAuthorizedSignatories) }}</textarea>
                @error('cfa_authorized_signatories')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="cfa-paper-size" class="mb-1 block text-sm font-medium text-slate-700">Certificate paper size</label>
                <select id="cfa-paper-size" name="cfa_paper_size" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 @error('cfa_paper_size') border-red-500 @enderror" required>
                    @foreach(['A4', 'Letter', 'Legal'] as $paperSize)
                        <option value="{{ $paperSize }}" @selected(old('cfa_paper_size', $cfaPaperSize) === $paperSize)>{{ $paperSize }}</option>
                    @endforeach
                </select>
                @error('cfa_paper_size')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <fieldset class="grid gap-4 rounded-xl border border-slate-200 p-4 md:col-span-2 md:grid-cols-2">
                <legend class="px-2 font-semibold">Complaint and hearing documents</legend>
                <p class="text-sm text-slate-600 md:col-span-2">Confirm the current authorized official and actual paper size with the barangay before deployment. Settings changes apply to newly prepared revisions.</p>
                @foreach(['document_barangay_name' => ['Barangay name on documents', $settings->firstWhere('key', 'barangay_name')?->value ?? ''], 'document_official_name' => ['Authorized official name', ''], 'document_official_title' => ['Authorized official title', ''], 'document_province' => ['Province', 'Davao del Sur'], 'document_city' => ['City', 'Digos']] as $key => [$label, $default])
                <label>{{ $label }}<input name="{{ $key }}" maxlength="255" value="{{ old($key, $settings->firstWhere('key', $key)?->value ?? $default) }}" class="mt-1 w-full rounded-lg border border-slate-300 p-2">
                @error($key)<span class="text-sm text-red-700">{{ $message }}</span>@enderror</label>
                @endforeach
                <label>Document paper size<select name="document_paper_size" class="mt-1 w-full rounded-lg border border-slate-300 p-2">
                    @foreach(['A4' => 'A4', 'Letter' => 'Letter (8.5 × 11 in)', 'Legal' => 'Legal (8.5 × 14 in)', 'Folio' => 'Folio (8.5 × 13 in)'] as $value => $label)<option value="{{ $value }}" @selected(old('document_paper_size', $settings->firstWhere('key', 'document_paper_size')?->value ?? 'A4') === $value)>{{ $label }}</option>@endforeach
                </select></label>
            </fieldset>
            <div class="flex items-start gap-2">
                <input type="hidden" name="cfa_forms_approved" value="0">
                <input id="cfa-forms-approved" type="checkbox" name="cfa_forms_approved" value="1" @checked(old('cfa_forms_approved', $cfaFormsApproved) == '1' || old('cfa_forms_approved', $cfaFormsApproved) === true) class="mt-1 rounded border-slate-300">
                <label for="cfa-forms-approved" class="text-sm text-slate-700">I confirm these CFA templates have been reviewed and are ready for use by the barangay.</label>
                @error('cfa_forms_approved')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div class="md:col-span-2">
                <button type="submit" class="rounded-xl bg-[#800000] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#600000]">Save settings</button>
            </div>
        </form>
    </div>
</div>
@endsection
