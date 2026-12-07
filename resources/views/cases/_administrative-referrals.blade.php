@if($case->referrals->isNotEmpty() || auth()->user()->can('referRejectedComplaint', $case))
    <section class="space-y-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
        <h2 class="font-semibold">Administrative referral</h2>
        @foreach($case->referrals as $referral)
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 p-2.5 text-sm">
                <p>{{ $referral->receiving_office }} · {{ $referral->referral_date?->format('M j, Y') }} · {{ $referral->status }}</p>
                @can('referRejectedComplaint', $case)
                    @if($referral->status === 'Pending')
                        <form method="POST" action="{{ route('cases.referrals.complete', [$case, $referral]) }}" data-confirm="Mark this administrative referral completed?">
                            @csrf
                            <button type="submit" class="font-semibold text-[#800000]">Mark completed</button>
                        </form>
                    @endif
                @endcan
            </div>
        @endforeach
        @can('referRejectedComplaint', $case)
            <form method="POST" action="{{ route('cases.referrals.store', $case) }}" class="grid gap-3 sm:grid-cols-2">
                @csrf
                <label class="text-sm">Receiving office<input name="receiving_office" value="{{ old('receiving_office') }}" maxlength="255" required class="mt-1 block w-full rounded-lg border border-slate-300 p-2"></label>
                <label class="text-sm">Referral date<input type="date" name="referral_date" value="{{ old('referral_date') }}" required class="mt-1 block w-full rounded-lg border border-slate-300 p-2"></label>
                <label class="text-sm">Reference number<input name="reference_number" maxlength="255" value="{{ old('reference_number') }}" class="mt-1 block w-full rounded-lg border border-slate-300 p-2"></label>
                <label class="text-sm">Remarks<input name="remarks" maxlength="5000" value="{{ old('remarks') }}" class="mt-1 block w-full rounded-lg border border-slate-300 p-2"></label>
                <button type="submit" class="w-fit rounded-lg bg-[#800000] px-4 py-2 text-sm font-semibold text-white">Record administrative referral</button>
            </form>
        @endcan
    </section>
@endif
