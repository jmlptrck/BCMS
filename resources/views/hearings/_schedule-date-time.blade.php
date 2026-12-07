<div>
    <label for="scheduled-date" class="mb-1 block text-sm font-medium text-slate-700">Scheduled date</label>
    <input id="scheduled-date" type="date" name="scheduled_date" value="{{ old('scheduled_date', $scheduledAt?->format('Y-m-d')) }}" @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('scheduled_date'), 'border-slate-300' => ! $errors->has('scheduled_date')]) required>
    @error('scheduled_date')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
</div>
<div>
    <span class="mb-1 block text-sm font-medium text-slate-700">Scheduled time</span>
    <div class="grid grid-cols-3 gap-2">
        <div>
            <label for="scheduled-hour" class="mb-1 block text-xs font-medium text-slate-600">Hour</label>
            <input id="scheduled-hour" type="text" name="scheduled_hour" value="{{ old('scheduled_hour', $scheduledAt?->format('g')) }}" inputmode="numeric" pattern="[0-9]{1,2}" maxlength="2" data-validation-min="1" data-validation-max="12" placeholder="1-12" @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('scheduled_hour'), 'border-slate-300' => ! $errors->has('scheduled_hour')]) required>
            @error('scheduled_hour')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="scheduled-minute" class="mb-1 block text-xs font-medium text-slate-600">Minute</label>
            <input id="scheduled-minute" type="text" name="scheduled_minute" value="{{ old('scheduled_minute', $scheduledAt?->format('i')) }}" inputmode="numeric" pattern="[0-9]{1,2}" maxlength="2" data-validation-min="0" data-validation-max="59" placeholder="00-59" @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('scheduled_minute'), 'border-slate-300' => ! $errors->has('scheduled_minute')]) required>
            @error('scheduled_minute')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="scheduled-period" class="mb-1 block text-xs font-medium text-slate-600">AM/PM</label>
            <select id="scheduled-period" name="scheduled_period" @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('scheduled_period'), 'border-slate-300' => ! $errors->has('scheduled_period')]) required>
                <option value="AM" {{ old('scheduled_period', $scheduledAt?->format('A') ?? 'AM') === 'AM' ? 'selected' : '' }}>AM</option>
                <option value="PM" {{ old('scheduled_period', $scheduledAt?->format('A') ?? 'AM') === 'PM' ? 'selected' : '' }}>PM</option>
            </select>
            @error('scheduled_period')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
    </div>
</div>
