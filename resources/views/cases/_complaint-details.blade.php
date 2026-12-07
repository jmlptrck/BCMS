<label class="md:col-span-2">Requested relief or desired action
    <textarea name="requested_relief" rows="4" maxlength="50000" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2.5">{{ old('requested_relief', $case->requested_relief ?? '') }}</textarea>
    @error('requested_relief')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
</label>
