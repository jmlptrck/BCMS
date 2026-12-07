@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl space-y-4">
    @component('layouts.module-header', ['title' => 'Notifications'])
        @slot('actions')
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button type="submit" class="module-header-secondary">Mark all as read</button>
            </form>
        @endslot
    @endcomponent
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        @include('layouts.compact-pagination', ['paginator' => $notifications, 'navigationLabel' => 'Notification pagination'])
        @include('cases._notification-items')
    </section>
</div>
@endsection
