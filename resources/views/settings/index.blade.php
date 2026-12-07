@extends('layouts.app')

@section('content')
<div class="space-y-4">
    @include('layouts.module-header', ['title' => 'System settings'])

    <a href="{{ route('settings.document-templates.index') }}" class="inline-flex rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Edit document template wording</a>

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
            <div class="md:col-span-2">
                <label for="cfa-template" class="mb-1 block text-sm font-medium text-slate-700">Barangay-approved Certificate to File Action template</label>
                @if(! $cfaTemplateApproved)
                    <p class="mb-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">The current text is not marked as barangay-approved. Treat it as a configurable draft and review the exact wording before confirming it.</p>
                @endif
                <p class="mb-2 text-sm text-slate-600">Enter only wording approved by the barangay. No official wording is provided by this system. Available placeholders: <code>@{{barangay_name}}</code>, <code>@{{barangay_address}}</code>, <code>@{{barangay_contact}}</code>, <code>@{{case_number}}</code>, <code>@{{complaint_title}}</code>, <code>@{{complainant_name}}</code>, <code>@{{complainant_address}}</code>, <code>@{{respondents}}</code>, <code>@{{respondent_details}}</code>, <code>@{{complaint_date}}</code>, <code>@{{incident_date}}</code>, <code>@{{incident_location}}</code>, <code>@{{complaint_description}}</code>, <code>@{{conciliation_details}}</code>, <code>@{{grounds_for_certification}}</code>, <code>@{{outcome_date}}</code>, <code>@{{unresolved_reason}}</code>, <code>@{{certificate_date}}</code>, <code>@{{authorized_signatories}}</code>.</p>
                <textarea id="cfa-template" name="cfa_template" rows="12" maxlength="30000" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 @error('cfa_template') border-red-500 @enderror">{{ old('cfa_template', $cfaTemplate) }}</textarea>
                @error('cfa_template')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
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
                <input type="hidden" name="cfa_template_approved" value="0">
                <input id="cfa-template-approved" type="checkbox" name="cfa_template_approved" value="1" @checked(old('cfa_template_approved', $cfaTemplateApproved) == '1' || old('cfa_template_approved', $cfaTemplateApproved) === true) class="mt-1 rounded border-slate-300">
                <label for="cfa-template-approved" class="text-sm text-slate-700">I confirm this exact template wording has been approved by the barangay for use.</label>
                @error('cfa_template_approved')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div class="md:col-span-2">
                <button type="submit" class="rounded-xl bg-[#800000] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#600000]">Save settings</button>
            </div>
        </form>
    </div>
</div>
@endsection
