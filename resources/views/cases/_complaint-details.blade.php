<label class="md:col-span-2">Requested relief or desired action <span class="font-normal text-slate-500">(optional)</span>
    <textarea name="requested_relief" rows="4" maxlength="50000" placeholder="Leave blank if no specific action is being requested." class="case-narrative-input mt-1 w-full rounded-xl border border-slate-300 px-3 py-2.5">{{ old('requested_relief', $case->requested_relief ?? '') }}</textarea>
    @error('requested_relief')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
</label>
