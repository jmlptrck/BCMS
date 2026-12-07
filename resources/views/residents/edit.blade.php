@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    <h1 class="text-2xl font-bold text-slate-900">Edit resident</h1>

    <form method="POST" action="{{ route('residents.update', $resident) }}" class="mt-6 grid gap-6 md:grid-cols-2">
        @csrf
        @method('PUT')
        <div class="md:col-span-2">
            <label class="mb-1 block text-sm font-medium text-slate-700">Full name</label>
            <input name="full_name" value="{{ old('full_name', $resident->full_name) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
        </div>
        <div class="md:col-span-2">
            <label class="mb-1 block text-sm font-medium text-slate-700">Address</label>
            <input name="address" value="{{ old('address', $resident->address) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Purok</label>
            <input type="text" name="purok" value="{{ old('purok', $resident->purok) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Contact number</label>
            <input name="contact_number" value="{{ old('contact_number', $resident->contact_number) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5">
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Birth date</label>
            <input type="date" name="birth_date" value="{{ old('birth_date', $resident->birth_date?->format('Y-m-d')) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5">
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Gender</label>
            <select name="gender" class="w-full rounded-xl border border-slate-300 px-3 py-2.5">
                <option value="">Select</option>
                <option value="Male" {{ old('gender', $resident->gender) == 'Male' ? 'selected' : '' }}>Male</option>
                <option value="Female" {{ old('gender', $resident->gender) == 'Female' ? 'selected' : '' }}>Female</option>
                <option value="Prefer not to say" {{ old('gender', $resident->gender) == 'Prefer not to say' ? 'selected' : '' }}>Prefer not to say</option>
            </select>
        </div>
        <div class="md:col-span-2">
            <label class="mb-1 block text-sm font-medium text-slate-700">Remarks</label>
            <textarea name="remarks" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2.5">{{ old('remarks', $resident->remarks) }}</textarea>
        </div>
        <div class="md:col-span-2">
            <button type="submit" class="rounded-xl bg-[#800000] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#600000]">Update resident</button>
        </div>
    </form>
</div>
@endsection
