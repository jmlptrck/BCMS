<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\DatabaseBackupService;
use App\Services\DatabaseIntegrityCheckService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Native\Desktop\Dialog;
use Native\Desktop\Facades\Shell;
use Throwable;

class SystemMaintenanceController extends Controller
{
    public function index(Request $request, DatabaseBackupService $backups, DatabaseIntegrityCheckService $integrityChecks): View
    {
        $this->authorizeAdmin($request);
        $path = $backups->databasePath();
        $allHistory = $backups->history();
        $filter = $request->validate(['filter' => ['nullable', 'in:all,successful,failed,local,external']])['filter'] ?? 'all';
        $history = array_values(array_filter($allHistory, fn (array $entry): bool => match ($filter) {
            'successful' => ($entry['result'] ?? '') === 'Successful',
            'failed' => ($entry['result'] ?? '') !== 'Successful',
            'local' => ($entry['destination'] ?? '') === 'Local',
            'external' => ($entry['destination'] ?? '') !== 'Local',
            default => true,
        }));
        $userNames = User::query()->whereIn('id', collect($allHistory)->pluck('user_id')->filter()->unique())->pluck('name', 'id');
        $history = array_map(function (array $entry) use ($userNames): array {
            $entry['responsible_user'] = isset($entry['user_id']) ? $userNames->get($entry['user_id'], 'Account #'.$entry['user_id']) : 'Automatic system task';

            return $entry;
        }, $history);
        $databaseSize = is_file($path) ? filesize($path) : 0;
        foreach (['-wal', '-shm'] as $suffix) {
            if (is_file($path.$suffix)) {
                $databaseSize += filesize($path.$suffix) ?: 0;
            }
        }
        $dailyTime = (string) SystemSetting::value('backup_daily_time', '17:00');
        $externalPath = (string) SystemSetting::value('backup_external_path', '');
        $lastLocalBackup = collect($allHistory)->first(fn (array $item): bool => ($item['destination'] ?? '') === 'Local' && ($item['result'] ?? '') === 'Successful');
        $lastExternalBackup = collect($allHistory)->first(fn (array $item): bool => ($item['destination'] ?? '') !== 'Local' && ($item['result'] ?? '') === 'Successful');
        $lastAutomaticBackup = collect($allHistory)->first(fn (array $item): bool => str_starts_with((string) ($item['type'] ?? ''), 'Automatic') && ($item['result'] ?? '') === 'Successful');
        $externalOverdue = $externalPath !== '' && (! $lastExternalBackup || ! isset($lastExternalBackup['created_at']) || Carbon::parse($lastExternalBackup['created_at'])->lt(now()->subDays(7)));
        $integrityReport = $integrityChecks->latest();

        return view('maintenance.index', [
            'databasePath' => $path,
            'databaseSize' => $databaseSize,
            'databaseType' => DB::connection()->getDriverName(),
            'encryptionStatus' => 'Not encrypted (standard SQLite)',
            'backups' => $history,
            'successfulCount' => count(array_filter($allHistory, fn (array $item): bool => ($item['result'] ?? '') === 'Successful')),
            'lastLocalBackup' => $lastLocalBackup,
            'lastExternalBackup' => $lastExternalBackup,
            'lastAutomaticBackup' => $lastAutomaticBackup,
            'dailyTime' => $dailyTime,
            'externalPath' => $externalPath,
            'externalOverdue' => $externalOverdue,
            'lastIntegrity' => $integrityReport ? ['created_at' => $integrityReport['completed_at'] ?? null] : null,
            'integrityReport' => $integrityReport,
            'filter' => $filter,
        ]);
    }

    public function runIntegrityCheck(Request $request, DatabaseIntegrityCheckService $integrityChecks): RedirectResponse
    {
        $this->authorizeAdmin($request);
        try {
            $report = $integrityChecks->run((int) $request->user()->id);

            return back()->with('success', 'Read-only integrity check completed: '.$report['status'].'.');
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'The integrity check could not be completed. Check available storage and the application log.');
        }
    }

    public function create(Request $request, DatabaseBackupService $backups): RedirectResponse
    {
        $this->authorizeAdmin($request);

        try {
            $entry = $backups->create('Manual', (int) $request->user()->id);

            return back()->with('success', 'Encrypted backup created and verified: '.$entry['filename']);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Backup failed. '.$exception->getMessage());
        }
    }

    public function createPreUpdate(Request $request, DatabaseBackupService $backups): RedirectResponse
    {
        $this->authorizeAdmin($request);
        try {
            $entry = $backups->create('Pre-update', (int) $request->user()->id);

            return back()->with('success', 'Pre-update backup created and verified: '.$entry['filename']);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Pre-update backup failed. '.$exception->getMessage());
        }
    }

    public function storeSettings(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $validated = $request->validate([
            'backup_daily_time' => ['required', 'date_format:H:i'],
            'backup_external_path' => ['nullable', 'string', 'max:1000'],
        ]);
        $external = trim((string) ($validated['backup_external_path'] ?? ''));
        if ($external !== '' && ! is_dir($external)) {
            return back()->withErrors(['backup_external_path' => 'Choose an existing folder or connected drive.'])->withInput();
        }

        foreach (['backup_daily_time' => $validated['backup_daily_time'], 'backup_external_path' => $external] as $key => $value) {
            SystemSetting::query()->updateOrCreate(['key' => $key], ['group' => 'maintenance', 'value' => $value]);
        }
        $this->recordActivity((int) $request->user()->id, 'Backup schedule and destination settings updated.');

        return back()->with('success', 'Backup schedule and destination saved.');
    }

    public function chooseExternalFolder(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        try {
            $directory = Dialog::new()->title('Choose encrypted backup folder')->folders()->open();
            if (is_string($directory) && is_dir($directory)) {
                SystemSetting::query()->updateOrCreate(['key' => 'backup_external_path'], ['group' => 'maintenance', 'value' => $directory]);
                $this->recordActivity((int) $request->user()->id, 'External backup folder selected.');

                return back()->with('success', 'External backup folder selected.');
            }

            return back()->with('info', 'No folder was selected.');
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Folder selection is available in the NativePHP desktop app. You can enter an existing folder path instead.');
        }
    }

    public function verify(Request $request, string $backup, DatabaseBackupService $backups): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $entry = $this->findBackup($backups, $backup);
        abort_unless(($entry['result'] ?? '') === 'Successful' && ($entry['encrypted'] ?? false), 404);
        try {
            $result = $backups->verify((string) $entry['path'], isset($entry['sha256']) ? (string) $entry['sha256'] : null);

            return back()->with('success', "Backup verified: integrity {$result['integrity']}, {$result['tables']} tables.");
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Backup verification failed. '.$exception->getMessage());
        }
    }

    public function restore(Request $request, string $backup, DatabaseBackupService $backups): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $validated = $request->validate([
            'password' => ['required', 'string'],
            'confirm_restore' => ['accepted'],
        ]);
        if (! Hash::check($validated['password'], (string) $request->user()->password)) {
            return back()->withErrors(['password' => 'The password did not match this administrator account.']);
        }
        $entry = $this->findBackup($backups, $backup);
        abort_unless(($entry['result'] ?? '') === 'Successful' && ($entry['encrypted'] ?? false) && is_file((string) ($entry['path'] ?? '')), 404);

        try {
            $result = $backups->restore((string) $entry['path'], (int) $request->user()->id, isset($entry['sha256']) ? (string) $entry['sha256'] : null);

            return redirect()->route('maintenance.index')->with('success', "Database restored and verified ({$result['tables']} tables). The encrypted pre-restore safety backup remains available in Backup History.");
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Restore did not complete. The original database was preserved. '.$exception->getMessage());
        }
    }

    public function openLocation(Request $request, DatabaseBackupService $backups): RedirectResponse
    {
        $this->authorizeAdmin($request);
        try {
            Shell::showInFolder($backups->backupDirectory());

            return back();
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Open Backup Location is available in the NativePHP desktop app.');
        }
    }

    /** @return array<string, mixed> */
    private function findBackup(DatabaseBackupService $backups, string $id): array
    {
        return collect($backups->history())->firstWhere('id', $id) ?? abort(404);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->status === 'Active' && $request->user()?->hasRole('Administrator'), 403);
    }

    private function recordActivity(int $userId, string $description): void
    {
        if (Schema::hasTable('maintenance_activities')) {
            DB::table('maintenance_activities')->insert([
                'user_id' => $userId,
                'event' => 'Backup settings changed',
                'description' => $description,
                'created_at' => now(),
            ]);
        }
    }
}
