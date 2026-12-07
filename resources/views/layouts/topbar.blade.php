@php
    $navigation = [
        ['label' => 'Dashboard', 'route' => 'dashboard', 'section' => 'dashboard', 'icon' => 'M3 12l9-9 9 9M5 10v9a1 1 0 001 1h12a1 1 0 001-1v-9'],
        ['label' => 'Cases', 'route' => 'cases.index', 'section' => 'cases.*', 'icon' => 'M7 7V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v2M4 8h16v11H4zM4 12h16m-10 0v2h4v-2'],
        ['label' => 'Hearings', 'route' => 'hearings.index', 'section' => 'hearings.*', 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
        ['label' => 'Resolutions', 'route' => 'resolutions.index', 'section' => 'resolutions.*', 'icon' => 'm8 12 3 3 5-6m5 3a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z'],
        ['label' => 'Categories', 'route' => 'categories.index', 'section' => 'categories.*', 'icon' => 'M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z'],
        ['label' => 'Users', 'route' => 'users.index', 'section' => 'users.*', 'icon' => 'M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Zm-8 9a4 4 0 0 1 4-4h2a4 4 0 0 1 4 4m4-5v4m-2-2h4'],
    ];
    if (auth()->user()->can('manage-ltia-presentations')) {
        array_splice($navigation, 4, 0, [[
            'label' => 'LTIA',
            'route' => 'annual-presentations.index',
            'section' => 'annual-presentations.*',
            'icon' => 'M7 3h10v4H7zM5 7h14v14H5zM9 12h6m-6 4h6',
        ]]);
    }
    $userName = auth()->user()->name ?: 'User';
    $profileInitial = mb_strtoupper(mb_substr($userName, 0, 1));
    $settingsIcon = 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.57-1.065z M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z';
@endphp

<header id="app-topbar" class="sticky top-0 z-30 text-white">
    <div id="topbar-main" class="relative mx-auto flex min-h-16 w-full max-w-7xl flex-wrap items-center justify-between gap-x-3 gap-y-1.5 px-3 py-2 sm:px-5 lg:flex-nowrap lg:gap-x-4 lg:px-6 2xl:max-w-[1600px]">
        <a data-topbar-brand href="{{ route('dashboard') }}" aria-label="{{ config('app.display_name') }} dashboard" class="topbar-focus flex min-w-0 flex-1 items-center gap-2.5 rounded-xl lg:flex-initial">
            <span class="topbar-mark grid size-10 shrink-0 place-items-center rounded-xl" aria-hidden="true">
                <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 3 4.5 6v5.5c0 4.4 3.2 7.7 7.5 9.5 4.3-1.8 7.5-5.1 7.5-9.5V6L12 3Z M8.5 10h7m-6 0v5m5-5v5m-6.5 0h9" />
                </svg>
            </span>
            <span class="min-w-0 max-w-44 text-sm leading-tight font-bold wrap-anywhere sm:text-base">
                {{ config('app.display_name') }}
            </span>
        </a>

        <nav id="topbar-navigation" aria-label="Main navigation" class="order-3 min-w-0 basis-full overflow-x-auto overscroll-x-contain lg:order-0 lg:flex-1 lg:basis-auto">
            <div class="mx-auto flex w-max items-center gap-0.5 rounded-xl border border-white/12 bg-black/15 p-0.5 lg:p-1">
                @foreach($navigation as $item)
                    <a href="{{ route($item['route']) }}" class="topbar-link"
                       @if(request()->routeIs($item['section'])) aria-current="{{ request()->routeIs($item['route']) ? 'page' : 'location' }}" @endif>
                        <svg aria-hidden="true" class="topbar-link-icon size-[18px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="{{ $item['icon'] }}" />
                        </svg>
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </div>
        </nav>

        <div class="flex shrink-0 items-center gap-1.5 lg:border-l lg:border-white/15 lg:pl-3" role="group" aria-label="Account controls">
            @if($canViewActivities)
                <button id="activity-trigger" type="button" aria-label="Activity" title="Activity" aria-haspopup="dialog" aria-controls="activity-drawer" aria-expanded="false" class="topbar-link topbar-action cursor-pointer">
                    <svg aria-hidden="true" class="topbar-link-icon size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 12a9 9 0 1 1 2.6 6.4M3 12V6m0 6h6m3-5v5l3 2" />
                    </svg>
                    <span class="hidden sm:inline lg:hidden xl:inline">Activity</span>
                </button>
            @endif

            @if(auth()->user()->status === 'Active')
                <details data-notification-menu data-feed="{{ route('notifications.feed') }}" class="settings-menu">
                    <summary class="topbar-link topbar-action relative cursor-pointer list-none" aria-label="Notifications" title="Notifications">
                        <svg aria-hidden="true" class="topbar-link-icon size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0" />
                        </svg>
                        <span data-notification-count hidden class="absolute -top-1 -right-1 min-w-4 rounded-full bg-amber-300 px-1 text-center text-[10px] font-bold text-slate-950"></span>
                    </summary>
                    <div class="settings-dropdown absolute top-full right-3 z-50 mt-2 w-96 max-w-[calc(100%-1.5rem)] overflow-hidden rounded-2xl border border-rose-100 bg-white text-slate-900 shadow-2xl shadow-slate-950/25 sm:right-5 lg:right-6">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-rose-50 p-3">
                            <h2 class="text-sm font-semibold">Notifications</h2>
                            <form method="POST" action="{{ route('notifications.read-all') }}">
                                @csrf
                                <button type="submit" class="text-xs font-semibold text-[#800000]">Mark all as read</button>
                            </form>
                        </div>
                        <div data-notification-preview class="max-h-[55vh] overflow-y-auto"><p class="p-3 text-sm text-slate-600">Loading notifications…</p></div>
                        <a href="{{ route('notifications.index') }}" class="block border-t border-slate-200 px-3 py-2.5 text-center text-sm font-semibold text-[#800000] hover:bg-rose-50">View all notifications</a>
                    </div>
                </details>
            @endif

            @if($switchAccountsEnabled)
                <details class="account-switch-menu">
                    <summary aria-label="Switch account" title="Switch account" class="topbar-link topbar-action cursor-pointer list-none">
                        <svg aria-hidden="true" class="topbar-link-icon size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM5 20v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2M20 8v4m-2-2h4" />
                        </svg>
                        <span class="hidden sm:inline lg:hidden xl:inline">Switch account</span>
                    </summary>
                    <div class="settings-dropdown absolute top-full right-3 z-50 mt-2 w-80 max-w-[calc(100%-1.5rem)] overflow-hidden rounded-2xl border border-rose-100 bg-white text-slate-900 shadow-2xl shadow-slate-950/25 sm:right-5 lg:right-6">
                        <div class="border-b border-rose-100 bg-rose-50 px-3 py-2.5">
                            <h2 class="text-sm font-semibold">Switch account</h2>
                            <p class="mt-1 text-xs text-slate-600">Local testing only. Selecting an account switches immediately.</p>
                        </div>
                        <div class="max-h-[60vh] space-y-0.5 overflow-y-auto p-1.5">
                            @foreach($switchAccounts as $switchAccount)
                                @if($switchAccount->id === auth()->id())
                                    <div aria-current="true" class="flex items-center justify-between gap-3 rounded-lg bg-rose-50 px-2.5 py-2 text-sm">
                                        <span class="min-w-0">
                                            <span class="block truncate font-semibold">{{ $switchAccount->name }}</span>
                                            <span class="block truncate text-xs text-slate-500">{{ $switchAccount->email }} · {{ $switchAccount->role }}</span>
                                        </span>
                                        <span class="shrink-0 text-xs font-semibold text-[#800000]">Current</span>
                                    </div>
                                @else
                                    <form method="POST" action="{{ route('account.switch', $switchAccount) }}">
                                        @csrf
                                        <button type="submit" class="w-full rounded-lg px-2.5 py-2 text-left text-sm text-slate-700 hover:bg-rose-50 hover:text-[#800000] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-[#800000]">
                                            <span class="block truncate font-semibold">{{ $switchAccount->name }}</span>
                                            <span class="block truncate text-xs text-slate-500">{{ $switchAccount->email }} · {{ $switchAccount->role }}</span>
                                        </button>
                                    </form>
                                @endif
                            @endforeach
                        </div>
                    </div>
                </details>
            @endif

            <details class="settings-menu">
                <summary aria-label="Settings and account actions" title="Settings" class="topbar-link topbar-action cursor-pointer list-none" @if(request()->routeIs('settings.*')) data-active @endif>
                    <svg aria-hidden="true" class="topbar-link-icon size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="{{ $settingsIcon }}" />
                    </svg>
                    <span class="hidden sm:inline lg:hidden xl:inline">Settings</span>
                </summary>

                <div class="settings-dropdown absolute top-full right-3 z-50 mt-2 w-64 max-w-[calc(100%-1.5rem)] overflow-hidden rounded-2xl border border-rose-100 bg-white text-slate-900 shadow-2xl shadow-slate-950/25 sm:right-5 lg:right-6">
                    <div class="flex items-center gap-3 border-b border-rose-100 bg-rose-50 px-3 py-2.5">
                        <span class="topbar-mark grid size-8 shrink-0 place-items-center rounded-lg text-sm font-bold" aria-hidden="true">{{ $profileInitial }}</span>
                        <span class="min-w-0 truncate text-sm font-semibold">{{ $userName }}</span>
                    </div>
                    <div class="space-y-0.5 p-1.5">
                        @if(auth()->user()->canAccess('manage_settings') || auth()->user()->canManageCertificates())
                            <a href="{{ route('settings.index') }}" class="topbar-menu-link">
                                <svg aria-hidden="true" class="size-4 shrink-0 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $settingsIcon }}" /></svg>
                                Settings
                            </a>
                        @endif
                        @if(auth()->user()->canAccess('manage_document_templates'))
                            <a href="{{ route('settings.document-templates.index') }}" class="topbar-menu-link">Document templates</a>
                        @endif
                        @if(auth()->user()->hasRole('Administrator') && auth()->user()->status === 'Active')
                            <a href="{{ route('maintenance.index') }}" class="topbar-menu-link">
                                <svg aria-hidden="true" class="size-4 shrink-0 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v14H4zM8 9h8m-8 4h8m-8 3h5" /></svg>
                                System Maintenance
                            </a>
                        @endif
                        <a href="{{ route('profile') }}" class="topbar-menu-link">
                            <svg aria-hidden="true" class="size-4 shrink-0 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM5 20v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2" /></svg>
                            Profile
                        </a>
                        <form action="{{ route('logout') }}" method="POST" class="border-t border-slate-100 pt-1">
                            @csrf
                            <button type="submit" class="topbar-menu-link w-full text-left">
                                <svg aria-hidden="true" class="size-4 shrink-0 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h6a2 2 0 012 2v1" /></svg>
                                Logout
                            </button>
                        </form>
                    </div>
                </div>
            </details>

            <a href="{{ route('profile') }}" aria-label="Open profile" title="Profile" class="topbar-focus topbar-profile grid size-10 shrink-0 place-items-center rounded-full text-sm font-bold lg:size-11" @if(request()->routeIs('profile', 'profile.*')) aria-current="{{ request()->routeIs('profile') ? 'page' : 'location' }}" @endif>
                <span aria-hidden="true">{{ $profileInitial }}</span>
            </a>
        </div>
    </div>
</header>
