<?php

namespace App\Http\Middleware;

use App\Services\DatabaseBackupService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class RunScheduledDatabaseBackup
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->user()?->status === 'Active') {
            try {
                app(DatabaseBackupService::class)->runScheduled();
            } catch (\Throwable $exception) {
                Log::error('Scheduled BJMS database backup failed.', ['message' => $exception->getMessage()]);
            }
        }

        return $response;
    }
}
