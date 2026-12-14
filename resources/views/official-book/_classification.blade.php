@php($isRegisterEntry = $registerEntry ?? false)
<fieldset class="grid gap-3 rounded-xl border border-slate-200 p-3 md:col-span-2 md:grid-cols-2">
    <legend class="px-1 text-sm font-semibold">Official Book classification (optional)</legend>
    <label>Official Receipt Number<input name="{{ $isRegisterEntry ? 'receipt' : 'official_register[receipt]' }}" maxlength="100" value="{{ old($isRegisterEntry ? 'receipt' : 'official_register.receipt', $case->official_register['receipt'] ?? '') }}" class="mt-1 w-full"></label>
    <label>Nature of Case<select name="{{ $isRegisterEntry ? 'nature' : 'official_register[nature]' }}" class="mt-1 w-full"><option value="">Not recorded</option>@foreach(['Criminal', 'Civil', 'Others'] as $value)<option @selected(old($isRegisterEntry ? 'nature' : 'official_register.nature', $case->official_register['nature'] ?? '') === $value)>{{ $value }}</option>@endforeach</select></label>
</fieldset>
