<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ config('app.display_name') }}</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-slate-100 text-slate-800 antialiased">
        <div class="flex min-h-screen flex-col">
            @auth
                @php($canViewActivities = auth()->user()->canViewActivities())

                @include('layouts.topbar', ['canViewActivities' => $canViewActivities])
                @if($canViewActivities)
                    @include('layouts.activity-drawer')
                @endif
                @include('layouts.confirmation-dialog')
            @endauth

            <main class="w-full flex-1" data-module="{{ request()->routeIs('hearings.*') ? 'hearings' : (request()->routeIs('resolutions.*') ? 'resolutions' : (request()->routeIs('categories.*') ? 'categories' : (request()->routeIs('users.*') ? 'users' : (request()->routeIs('settings.*') ? 'settings' : (request()->routeIs('cases.documents.*') ? 'documents' : (request()->routeIs('cases.*') ? 'cases' : 'default')))))) }}">
                <div class="{{ request()->routeIs('hearings.index') ? 'w-full p-4 sm:p-5 lg:p-6' : (request()->routeIs('dashboard') ? 'mx-auto w-full max-w-7xl p-4 sm:p-6 2xl:max-w-[1600px]' : 'mx-auto max-w-7xl p-4 sm:p-6') }}">
                    @if (session('success'))
                        <div role="status" class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                            {{ session('success') }}
                        </div>
                    @endif

                    @if (session('error'))
                        <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                            {{ session('error') }}
                        </div>
                    @endif

                    @if (session('warning'))
                        <div role="alert" class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                            {{ session('warning') }}
                        </div>
                    @endif

                    @if ($errors->any())
                        <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                            Please correct the highlighted fields below.
                        </div>

                        <div id="server-field-errors" class="hidden" aria-hidden="true">
                            @foreach ($errors->getMessages() as $field => $messages)
                                @foreach ($messages as $message)
                                    <span data-field="{{ $field }}">{{ $message }}</span>
                                @endforeach
                            @endforeach
                        </div>
                    @endif

                    @yield('content')
                </div>
            </main>
        </div>

        @yield('scripts')
    </body>
</html>
