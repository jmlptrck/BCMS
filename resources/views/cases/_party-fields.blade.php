@foreach(['complainant' => 'Complainant', 'respondent' => 'Respondent'] as $role => $label)
@php
    $existing = isset($case) ? $case->parties->where('role', $role)->where('active', true)->sortByDesc('is_primary')->values() : collect();
    $primary = $existing->first();
    $additional = old($role.'s', session()->hasOldInput($role.'_name') ? [] : $existing->slice(1)->map(fn ($p) => $p->only(['id','full_name','address','contact_number','capacity']))->values()->all());
@endphp
<fieldset class="md:col-span-2 rounded-xl border border-slate-200 p-4" data-party-group="{{ $role }}">
    <legend class="px-2 font-semibold">{{ $label }}s</legend>
    <div class="grid gap-3 md:grid-cols-2">
        <label>Full name
            <input name="{{ $role }}_name" required maxlength="255" value="{{ old($role.'_name', $primary?->full_name ?? (isset($case) ? $case->{$role.'_display_name'} : '')) }}" class="w-full rounded-lg border border-slate-300 p-2">
            @error($role.'_name')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
        </label>
        <label>Address or Purok (optional)<input name="{{ $role }}_address" maxlength="2000" placeholder="Enter address or Purok, if known." value="{{ old($role.'_address', $primary?->address) }}" class="w-full rounded-lg border border-slate-300 p-2"></label>
        <label>Contact number (optional)<input name="{{ $role }}_contact" maxlength="50" value="{{ old($role.'_contact', $primary?->contact_number ?? ($case->{$role.'_contact'} ?? '')) }}" class="w-full rounded-lg border border-slate-300 p-2"></label>
        @isset($case)
        <label>Representative or capacity (optional)<input name="{{ $role }}_capacity" maxlength="255" value="{{ old($role.'_capacity', $primary?->capacity) }}" class="w-full rounded-lg border border-slate-300 p-2"></label>
        @endisset
    </div>
    <div data-additional-parties class="mt-4 space-y-4">
        @foreach($additional as $index => $party)
        <div data-party-row class="grid gap-3 rounded-lg border border-slate-200 p-3 md:grid-cols-2">
            <input type="hidden" name="{{ $role }}s[{{ $index }}][id]" value="{{ $party['id'] ?? '' }}">
            @foreach(array_merge(['full_name' => 'Full name', 'address' => 'Address or Purok (optional)', 'contact_number' => 'Contact number (optional)'], isset($case) ? ['capacity' => 'Representative or capacity (optional)'] : []) as $field => $fieldLabel)
            <label>{{ $fieldLabel }}<input name="{{ $role }}s[{{ $index }}][{{ $field }}]" value="{{ $party[$field] ?? '' }}" @required($field === 'full_name') @if($field === 'address') placeholder="Enter address or Purok, if known." @endif maxlength="{{ $field === 'address' ? 2000 : ($field === 'contact_number' ? 50 : 255) }}" class="w-full rounded-lg border border-slate-300 p-2">
            @error($role.'s.'.$index.'.'.$field)<span class="text-sm text-red-700">{{ $message }}</span>@enderror</label>
            @endforeach
            <button type="button" data-remove-party class="text-left text-sm text-red-700">Remove {{ strtolower($label) }}</button>
        </div>
        @endforeach
    </div>
    <template>
        <div data-party-row class="grid gap-3 rounded-lg border border-slate-200 p-3 md:grid-cols-2">
            @foreach(array_merge(['full_name' => 'Full name', 'address' => 'Address or Purok (optional)', 'contact_number' => 'Contact number (optional)'], isset($case) ? ['capacity' => 'Representative or capacity (optional)'] : []) as $field => $fieldLabel)
            <label>{{ $fieldLabel }}<input data-field="{{ $field }}" @required($field === 'full_name') @if($field === 'address') placeholder="Enter address or Purok, if known." @endif maxlength="{{ $field === 'address' ? 2000 : ($field === 'contact_number' ? 50 : 255) }}" class="w-full rounded-lg border border-slate-300 p-2"></label>
            @endforeach
            <button type="button" data-remove-party class="text-left text-sm text-red-700">Remove {{ strtolower($label) }}</button>
        </div>
    </template>
    @error($role.'s')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
    <button type="button" data-add-party class="mt-3 font-semibold text-[#800000]">Add {{ $label }}</button>
</fieldset>
@endforeach
@push('case-form-scripts')
<script>
(() => {
    const form = document.querySelector('[data-case-form]');
    const title = form.querySelector('[data-generated-case-title]');
    const namesFor = role => Array.from(
        form.querySelectorAll('[data-party-group="' + role + '"] input[required]'),
        field => field.value.trim()
    ).filter(Boolean).join(', ');

    function updateTitle() {
        const sides = [namesFor('complainant'), namesFor('respondent')];
        title.value = sides.filter(Boolean).join(' vs. ');
    }

    form.querySelectorAll('[data-party-group]').forEach(group => {
        const rows = group.querySelector('[data-additional-parties]');
        let next = Math.max(-1, ...Array.from(rows.querySelectorAll('[name]'),
            input => Number(input.name.match(/\[(\d+)\]/)?.[1] ?? -1))) + 1;
        group.querySelector('[data-add-party]').addEventListener('click', () => {
            const fragment = group.querySelector('template').content.cloneNode(true);
            fragment.querySelectorAll('[data-field]').forEach(input => {
                input.name = group.dataset.partyGroup + 's[' + next + '][' + input.dataset.field + ']';
            });
            rows.append(fragment);
            next++;
            rows.lastElementChild.querySelector('input[required]').focus();
        });
        group.addEventListener('input', updateTitle);
        group.addEventListener('click', event => {
            if (event.target.matches('[data-remove-party]')) {
                event.target.closest('[data-party-row]').remove();
                updateTitle();
            }
        });
    });
    updateTitle();
})();
</script>
@endpush
