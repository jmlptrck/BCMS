<div>
    <!-- It is never too late to be what you might have been. - George Eliot -->
</div>
@extends('layouts.app')

@section('content')
<div class="space-y-4">
    @include('layouts.module-header', ['title' => 'Document settings'])

    <section class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-950">
        <h2 class="font-semibold">Print details for case documents</h2>
        <p class="mt-1">These details fill in complaint and hearing document templates automatically. Use the actual barangay and authorized official information.</p>
        <p class="mt-1">CFA template wording and other system settings remain available to Administrators.</p>
    </section>

    <form method="POST" action="{{ route('settings.store') }}" class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:grid-cols-2">
        @csrf
        <label class="text-sm font-medium text-slate-700 sm:col-span-2">Barangay name on documents
            <input name="document_barangay_name" value="{{ old('document_barangay_name', $settings->get('document_barangay_name')) }}" required maxlength="255" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2">
            @error('document_barangay_name')<span class="mt-1 block text-red-700">{{ $message }}</span>@enderror
        </label>
        <label class="text-sm font-medium text-slate-700">Authorized official name
            <input name="document_official_name" value="{{ old('document_official_name', $settings->get('document_official_name')) }}" required maxlength="255" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2">
            @error('document_official_name')<span class="mt-1 block text-red-700">{{ $message }}</span>@enderror
        </label>
        <label class="text-sm font-medium text-slate-700">Authorized official title
            <input name="document_official_title" value="{{ old('document_official_title', $settings->get('document_official_title')) }}" required maxlength="255" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2">
            @error('document_official_title')<span class="mt-1 block text-red-700">{{ $message }}</span>@enderror
        </label>
        <label class="text-sm font-medium text-slate-700">City or municipality
            <input name="document_city" value="{{ old('document_city', $settings->get('document_city', 'Digos')) }}" maxlength="255" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2">
            @error('document_city')<span class="mt-1 block text-red-700">{{ $message }}</span>@enderror
        </label>
        <label class="text-sm font-medium text-slate-700">Province
            <input name="document_province" value="{{ old('document_province', $settings->get('document_province', 'Davao del Sur')) }}" maxlength="255" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2">
            @error('document_province')<span class="mt-1 block text-red-700">{{ $message }}</span>@enderror
        </label>
        <label class="text-sm font-medium text-slate-700 sm:col-span-2">Document paper size
            <select name="document_paper_size" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 sm:max-w-xs">
                @foreach(['A4', 'Letter', 'Legal', 'Folio'] as $paperSize)
                    <option value="{{ $paperSize }}" @selected(old('document_paper_size', $settings->get('document_paper_size', 'A4')) === $paperSize)>{{ $paperSize }}</option>
                @endforeach
            </select>
            @error('document_paper_size')<span class="mt-1 block text-red-700">{{ $message }}</span>@enderror
        </label>
        <div class="sm:col-span-2">
            <button type="submit" class="rounded-lg bg-[#800000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#600000]">Save document settings</button>
        </div>
    </form>
</div>
@endsection
