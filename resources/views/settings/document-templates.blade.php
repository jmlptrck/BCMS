@extends('layouts.app')

@section('content')
<div class="space-y-5">
    @include('layouts.module-header', ['title' => 'Document templates'])

    @if(session('success'))
        <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">{{ session('success') }}</div>
    @endif

    <section class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-950">
        <h2 class="font-semibold">Wording only</h2>
        <p class="mt-1">Edit printed text without changing document layout or data fields. Changes apply to newly prepared revisions; saved documents stay unchanged. Preview uses fictional sample data only and does not save a document.</p>
        <p class="mt-1">Shared wording edits apply to all five templates in the selected language.</p>
        <p class="mt-1">Confirm official wording with the barangay before use. For the Officer’s Return, keep the <code>:recipient</code> placeholder in both delivery-method fields.</p>
    </section>

    <form method="GET" action="{{ route('settings.document-templates.index') }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <label class="text-sm font-medium text-slate-700">Template
            <select name="type" class="mt-1 block rounded-lg border border-slate-300 px-3 py-2">
                @foreach($documentTypes as $type => $label)
                    <option value="{{ $type }}" @selected($selectedType === $type)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm font-medium text-slate-700">Language
            <select name="language" class="mt-1 block rounded-lg border border-slate-300 px-3 py-2">
                @foreach($languages as $code => $label)
                    <option value="{{ $code }}" @selected($selectedLanguage === $code)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Load template</button>
    </form>

    <form method="POST" action="{{ route('settings.document-templates.update') }}" class="space-y-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        @csrf
        <input type="hidden" name="type" value="{{ $selectedType }}">
        <input type="hidden" name="language" value="{{ $selectedLanguage }}">
        @error('common')
            <p role="alert" class="text-sm text-red-700">{{ $message }}</p>
        @enderror
        @error('wording')
            <p role="alert" class="text-sm text-red-700">{{ $message }}</p>
        @enderror

        @foreach(['common' => 'Shared wording', 'wording' => $documentTypes[$selectedType].' wording'] as $group => $heading)
            <fieldset class="grid gap-4 rounded-xl border border-slate-200 p-4 sm:grid-cols-2">
                <legend class="px-2 font-semibold text-slate-900">{{ $heading }}</legend>
                @foreach($fields[$group] as $key => $field)
                    <label class="text-sm font-medium text-slate-700">{{ $field['label'] }}
                        <textarea name="{{ $group }}[{{ $key }}]" rows="2" maxlength="2000" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 @error($group.'.'.$key) border-red-500 @enderror">{{ old($group.'.'.$key, $field['value']) }}</textarea>
                        @error($group.'.'.$key)
                            <span class="mt-1 block text-sm font-normal text-red-700">{{ $message }}</span>
                        @enderror
                    </label>
                @endforeach
            </fieldset>
        @endforeach

        <div class="flex flex-wrap gap-3">
            <button type="submit" class="rounded-xl bg-[#800000] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#600000]">Save wording</button>
            <button type="submit" formaction="{{ route('settings.document-templates.preview') }}" formtarget="_blank" class="rounded-xl border border-slate-300 px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Preview with sample data</button>
        </div>
    </form>
</div>
@endsection
