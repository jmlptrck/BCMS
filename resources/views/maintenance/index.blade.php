@extends('layouts.app')

@section('content')
<div class="space-y-5">
    @include('layouts.module-header', ['title' => 'System Maintenance'])

    @if(session('success'))<div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('success') }}</div>@endif
    @if(session('error'))<div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">{{ session('error') }}</div>@endif
    @if(session('info'))<div role="status" class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">{{ session('info') }}</div>@endif

    <section aria-labelledby="database-info-heading" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div><h2 id="database-info-heading" class="text-lg font-bold text-slate-900">A. Database Information</h2><p class="text-sm text-slate-600">Verified from the active Laravel SQLite connection.</p></div>
            <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-900">Encryption: {{ $encryptionStatus }}</span>
        </div>
        <dl class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl bg-slate-50 p-3"><dt class="text-slate-500">Active database</dt><dd class="mt-1 break-all font-semibold text-slate-900">{{ $databasePath }}</dd></div>
            <div class="rounded-xl bg-slate-50 p-3"><dt class="text-slate-500">Database type</dt><dd class="mt-1 font-semibold text-slate-900">{{ strtoupper($databaseType) }} · {{ number_format($databaseSize / 1024 / 1024, 2) }} MB</dd></div>
            <div class="rounded-xl bg-slate-50 p-3"><dt class="text-slate-500">Successful backups</dt><dd class="mt-1 font-semibold text-slate-900">{{ $successfulCount }}</dd></div>
            <div class="rounded-xl bg-slate-50 p-3"><dt class="text-slate-500">Last integrity check</dt><dd class="mt-1 font-semibold text-slate-900">{{ $lastIntegrity['created_at'] ?? 'Not verified yet' }}</dd></div>
        </dl>
        <div class="mt-3 grid gap-3 text-sm sm:grid-cols-3">
            <div class="rounded-xl border border-slate-200 p-3"><div class="text-slate-500">Last successful local backup</div><div class="mt-1 font-semibold text-slate-900">{{ $lastLocalBackup['created_at'] ?? 'None yet' }}</div></div>
            <div class="rounded-xl border border-slate-200 p-3"><div class="text-slate-500">Last successful external backup</div><div class="mt-1 font-semibold {{ $externalOverdue ? 'text-amber-800' : 'text-slate-900' }}">{{ $lastExternalBackup['created_at'] ?? 'Not configured or completed' }} @if($externalOverdue) · Overdue @endif</div></div>
            <div class="rounded-xl border border-slate-200 p-3"><div class="text-slate-500">Daily schedule status</div><div class="mt-1 font-semibold text-slate-900">{{ $dailyTime }} · {{ now()->format('H:i') >= $dailyTime && (!$lastAutomaticBackup || substr($lastAutomaticBackup['created_at'], 0, 10) !== now()->toDateString()) ? 'Due' : 'Configured' }}</div></div>
        </div>
        <p class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950"><strong>Live database protection:</strong> this NativePHP runtime uses standard SQLite; SQLCipher is not present. The database file itself is therefore not encrypted by this feature. Encrypted backup files use AES-256-GCM with a key protected for the current Windows user. Windows EFS is unavailable on this computer; have an authorized administrator verify BitLocker protection before storing confidential records here.</p>
        <p class="mt-2 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-900"><strong>Backup coverage limitation:</strong> current backups contain the SQLite database but do not bundle externally stored scans or uploaded supporting files. Those files may need separate protected copies for complete recovery.</p>
    </section>

    <div class="grid gap-5 xl:grid-cols-2">
        <section aria-labelledby="backup-schedule-heading" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 id="backup-schedule-heading" class="text-lg font-bold text-slate-900">B. Automatic Backup Schedule</h2>
            <p class="mt-1 text-sm text-slate-600">Daily after the selected time while BJMS is open. If the app was closed, it catches up on the next signed-in request and records the run.</p>
            <form method="POST" action="{{ route('maintenance.settings.store') }}" class="mt-4 space-y-4">
                @csrf
                <label class="block text-sm font-medium text-slate-700">Daily backup time
                    <input type="time" name="backup_daily_time" value="{{ old('backup_daily_time', $dailyTime) }}" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 sm:max-w-xs">
                </label>
                @error('backup_daily_time')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                <label class="block text-sm font-medium text-slate-700">External backup folder (optional)
                    <input type="text" name="backup_external_path" value="{{ old('backup_external_path', $externalPath) }}" maxlength="1000" placeholder="Choose a connected USB drive folder" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2">
                </label>
                @error('backup_external_path')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                <div class="flex flex-wrap gap-2">
                    <button class="rounded-lg bg-[#800000] px-4 py-2 text-sm font-semibold text-white hover:bg-[#650000]">Save schedule</button>
                    <button form="choose-external-folder" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Choose folder…</button>
                </div>
                <p class="text-xs text-slate-500">External copies are attempted for manual backups and the weekly backup. They remain encrypted. No cloud backup is configured.</p>
            </form>
            <form id="choose-external-folder" method="POST" action="{{ route('maintenance.external-folder') }}">@csrf</form>
        </section>

        <section aria-labelledby="security-heading" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 id="security-heading" class="text-lg font-bold text-slate-900">C. Encryption and Security</h2>
            <ul class="mt-3 space-y-2 text-sm text-slate-700">
                <li><span class="font-semibold text-emerald-700">Encrypted backups:</span> AES-256-GCM; files are authenticated when verified.</li>
                <li><span class="font-semibold text-emerald-700">Key storage:</span> Windows DPAPI, current-user scope; key is stored outside backup files.</li>
                <li><span class="font-semibold text-amber-800">Database file:</span> standard SQLite, not full-disk encrypted by this feature.</li>
                <li><span class="font-semibold text-slate-700">Access:</span> active Administrator account only; restoration asks for the current password.</li>
            </ul>
        </section>
    </div>

    <section aria-labelledby="history-heading" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-5">
            <div><h2 id="history-heading" class="text-lg font-bold text-slate-900">D. Backup History</h2><p class="text-sm text-slate-600">History is stored in the app’s private data folder; backup records contain no case details.</p></div>
            <div class="flex flex-wrap gap-2">
                <form method="GET" action="{{ route('maintenance.index') }}"><label for="backup-filter" class="sr-only">Filter backups</label><select id="backup-filter" name="filter" onchange="this.form.submit()" class="rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="all" @selected($filter === 'all')>All backups</option><option value="successful" @selected($filter === 'successful')>Successful</option><option value="failed" @selected($filter === 'failed')>Failed</option><option value="local" @selected($filter === 'local')>Local</option><option value="external" @selected($filter === 'external')>External</option></select></form>
                <form method="POST" action="{{ route('maintenance.backups.create') }}">@csrf<button class="rounded-lg bg-[#800000] px-4 py-2 text-sm font-semibold text-white hover:bg-[#650000]">Create encrypted backup</button></form>
                <form method="POST" action="{{ route('maintenance.backups.pre-update') }}">@csrf<button class="rounded-lg border border-amber-300 px-4 py-2 text-sm font-semibold text-amber-900 hover:bg-amber-50">Pre-update backup</button></form>
                <form method="POST" action="{{ route('maintenance.open-backups') }}">@csrf<button class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Open backup location</button></form>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600"><tr><th class="px-4 py-3">File and date</th><th class="px-4 py-3">Type / destination</th><th class="px-4 py-3">Size</th><th class="px-4 py-3">Verification</th><th class="px-4 py-3">Result</th><th class="px-4 py-3">Actions</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($backups as $backup)
                        <tr>
                            <td class="px-4 py-3"><div class="font-semibold text-slate-900">{{ $backup['filename'] ?? 'Backup operation' }}</div><div class="text-xs text-slate-500">{{ $backup['created_at'] ?? '' }} · {{ $backup['responsible_user'] ?? (!empty($backup['user_id']) ? 'Account #'.$backup['user_id'] : 'Automatic system task') }}</div>@if(!empty($backup['error']))<div class="mt-1 text-xs text-red-700">{{ $backup['error'] }}</div>@endif</td>
                            <td class="px-4 py-3">{{ $backup['type'] ?? '—' }}<div class="max-w-60 truncate text-xs text-slate-500" title="{{ $backup['destination'] ?? '' }}">{{ $backup['destination'] ?? '—' }}</div></td>
                            <td class="px-4 py-3">{{ number_format(((int) ($backup['size'] ?? 0)) / 1024, 1) }} KB @if(!empty($backup['sha256']))<div class="max-w-48 truncate text-xs text-slate-500" title="SHA-256 {{ $backup['sha256'] }}">SHA-256 {{ substr($backup['sha256'], 0, 16) }}…</div>@endif</td>
                            <td class="px-4 py-3">@if(($backup['verified'] ?? false) && ($backup['integrity'] ?? '') === 'ok')<span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800">Verified · Encrypted</span>@elseif(($backup['encrypted'] ?? false))<span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-900">Not verified</span>@else<span class="rounded-full bg-red-100 px-2.5 py-1 text-xs font-semibold text-red-800">Unavailable</span>@endif</td>
                            <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ ($backup['result'] ?? '') === 'Successful' ? 'bg-emerald-100 text-emerald-800' : (($backup['result'] ?? '') === 'Expired' ? 'bg-slate-100 text-slate-700' : 'bg-red-100 text-red-800') }}">{{ $backup['result'] ?? 'Unknown' }}</span></td>
                            <td class="px-4 py-3"><div class="flex flex-wrap gap-2">
                                @if(($backup['result'] ?? '') === 'Successful' && ($backup['encrypted'] ?? false) && is_file((string) ($backup['path'] ?? '')))
                                    <form method="POST" action="{{ route('maintenance.backups.verify', $backup['id']) }}">@csrf<button class="rounded-md border border-slate-300 px-2.5 py-1.5 text-xs font-semibold hover:bg-slate-50">Verify</button></form>
                                    <details class="relative"><summary class="cursor-pointer rounded-md border border-red-300 px-2.5 py-1.5 text-xs font-semibold text-red-800">Restore…</summary><form method="POST" action="{{ route('maintenance.backups.restore', $backup['id']) }}" class="absolute right-0 z-20 mt-2 w-72 rounded-xl border border-slate-200 bg-white p-4 shadow-xl">@csrf<p class="text-xs text-slate-600">Restore {{ $backup['filename'] }} ({{ number_format(((int) ($backup['size'] ?? 0)) / 1024, 1) }} KB). A verified safety backup is created first. Close other BJMS windows before continuing.</p><label class="mt-3 block text-xs font-semibold text-slate-700">Confirm your password<input type="password" name="password" required autocomplete="current-password" class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2"></label>@error('password')<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror<label class="mt-3 flex gap-2 text-xs text-red-800"><input type="checkbox" name="confirm_restore" value="1" required> I confirm I want to replace the active database.</label><button class="mt-3 w-full rounded-md bg-red-800 px-3 py-2 text-xs font-bold text-white">Verify and restore</button></form></details>
                                @endif
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">No backup records yet. Create an encrypted backup to begin.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-200 px-5 py-3 text-xs text-slate-500">Retention keeps up to seven recent daily backups and four weekly snapshots. A backup file is removed from this list only after the retention check; at least one verified local copy is preserved.</div>
    </section>

    <section aria-labelledby="recovery-tests-heading" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 id="recovery-tests-heading" class="text-lg font-bold text-slate-900">E. Backup and Recovery Testing</h2>
        <p class="mt-2 rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm text-slate-700"><strong>Recovery test status: Not yet tested.</strong> Backup verification checks encryption, SQLite integrity, and the BJMS schema in a temporary location. A full packaged-app recovery and sign-in test has not been run, so the system does not mark recovery as tested.</p>
    </section>

    <section aria-labelledby="integrity-check-heading" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 id="integrity-check-heading" class="text-lg font-bold text-slate-900">F. Data Integrity Check</h2>
                <p class="mt-1 text-sm text-slate-600">Checks the active SQLite database and key BCMS relationships. This check is read-only and does not repair or remove records.</p>
            </div>
            <form method="POST" action="{{ route('maintenance.integrity-check') }}">
                @csrf
                <button class="rounded-lg bg-[#800000] px-4 py-2 text-sm font-semibold text-white hover:bg-[#650000]">Run integrity check</button>
            </form>
        </div>
        @if($integrityReport)
            <div class="mt-4 flex flex-wrap items-center gap-2 text-sm">
                <span class="rounded-full px-3 py-1 font-semibold {{ $integrityReport['status'] === 'Passed' ? 'bg-emerald-100 text-emerald-800' : ($integrityReport['status'] === 'Failed' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-900') }}">{{ $integrityReport['status'] }}</span>
                <span class="text-slate-600">Last completed {{ \Illuminate\Support\Carbon::parse($integrityReport['completed_at'])->timezone(config('app.timezone'))->format('M j, Y g:i A') }}</span>
            </div>
            <div class="mt-4 space-y-3">
                @foreach($integrityReport['checks'] as $check)
                    <details class="rounded-xl border border-slate-200 p-3" @if($check['status'] !== 'Passed') open @endif>
                        <summary class="cursor-pointer text-sm font-semibold text-slate-800">{{ $check['name'] }} <span class="ml-2 text-xs {{ $check['status'] === 'Passed' ? 'text-emerald-700' : ($check['status'] === 'Failed' ? 'text-red-700' : 'text-amber-800') }}">{{ $check['status'] }}</span></summary>
                        <ul class="mt-3 space-y-2">
                            @foreach($check['findings'] as $finding)
                                <li class="rounded-lg bg-slate-50 p-3 text-sm">
                                    <p class="font-medium text-slate-800">{{ $finding['issue'] }} @if($finding['record_id'])<span class="text-xs text-slate-500">Record ID: {{ $finding['record_id'] }}</span>@endif</p>
                                    <p class="mt-1 text-xs text-slate-600">{{ $finding['recommendation'] }}</p>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endforeach
            </div>
        @else
            <p class="mt-4 rounded-xl bg-slate-50 p-3 text-sm text-slate-600">No integrity check has been run yet.</p>
        @endif
    </section>
</div>
@endsection
