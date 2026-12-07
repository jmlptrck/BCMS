<ul class="divide-y divide-slate-200">
    @forelse($notifications as $notification)
        @php
            [$title, $description] = match ($notification->event) {
                \App\Models\CaseUpdate::COMPLAINT_ACCEPTED => ['Complaint accepted', 'Open the case to continue KP processing.'],
                \App\Models\CaseUpdate::COMPLAINT_REJECTED => ['Complaint rejected', 'Open the case to see the reason and recommended action.'],
                default => ['New complaint registered', $notification->approval_status === \App\Models\CaseModel::PENDING_APPROVAL ? 'Awaiting Captain review.' : 'A review decision has been recorded.'],
            };
        @endphp
        <li class="flex items-start justify-between gap-2 px-3 py-2.5 {{ $notification->read_at ? 'bg-white' : 'bg-amber-50' }}">
            <form method="POST" action="{{ route('notifications.open', $notification->id) }}" class="min-w-0 flex-1">
                @csrf
                <button type="submit" class="block w-full rounded text-left hover:text-[#800000] focus-visible:outline-2">
                    <span class="flex items-center gap-1.5 text-sm font-semibold">
                        @unless($notification->read_at)<span class="size-2 shrink-0 rounded-full bg-amber-500" aria-label="Unread" role="img"></span>@endunless
                        {{ $title }}
                    </span>
                    <span class="block text-xs font-medium">{{ $notification->case_number }} · {{ $notification->category ?? 'General' }}</span>
                    <span class="block text-xs wrap-anywhere text-slate-600">{{ $notification->review_note ? \Illuminate\Support\Str::limit($notification->review_note, 150) : $description }}</span>
                    <span class="mt-1 block text-xs text-slate-600">{{ \Illuminate\Support\Carbon::parse($notification->created_at)->timezone('Asia/Manila')->format('M j, Y g:i A') }} · {{ $notification->read_at ? 'Read' : 'Unread' }}</span>
                </button>
            </form>
            @unless($notification->read_at)
                <form method="POST" action="{{ route('notifications.read', $notification->id) }}" class="shrink-0">
                    @csrf
                    <button type="submit" class="rounded px-1.5 py-1 text-xs font-semibold text-[#800000] hover:bg-amber-100">Mark as read</button>
                </form>
            @endunless
        </li>
    @empty
        <li class="px-3 py-5 text-center text-sm text-slate-600">No notifications yet.</li>
    @endforelse
</ul>
