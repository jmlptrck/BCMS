<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AdminCaseController;
use App\Http\Controllers\AdminLtiaPacketController;
use App\Http\Controllers\AnnualCasePresentationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CaseCategoryController;
use App\Http\Controllers\CaseCertificateController;
use App\Http\Controllers\CaseController;
use App\Http\Controllers\CaseDocumentController;
use App\Http\Controllers\CaseNotificationController;
use App\Http\Controllers\CaseReferralController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentTemplateController;
use App\Http\Controllers\HearingController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\OfficialBookController;
use App\Http\Controllers\ResolutionController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SystemMaintenanceController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/', [AuthController::class, 'showLogin'])->name('home');
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

Route::middleware(['auth', 'case.open', 'backup.schedule'])->group(function () {
    Route::post('/switch-account/{user}', [AuthController::class, 'switchAccount'])
        ->whereNumber('user')
        ->name('account.switch');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::middleware('can:manage-ltia-presentations')->group(function () {
        Route::get('/annual-presentations/{presentation}/documents/{caseIndex}/{documentIndex}', [AnnualCasePresentationController::class, 'document'])->whereNumber(['presentation', 'caseIndex', 'documentIndex'])->name('annual-presentations.documents.show');
        Route::get('/annual-presentations', [AnnualCasePresentationController::class, 'index'])->name('annual-presentations.index');
        Route::post('/annual-presentations', [AnnualCasePresentationController::class, 'store'])->name('annual-presentations.store');
        Route::get('/annual-presentations/{presentation}', [AnnualCasePresentationController::class, 'show'])
            ->whereNumber('presentation')
            ->name('annual-presentations.show');
    });
    Route::get('/activities', ActivityController::class)->name('activities.index');
    Route::get('/notifications', [CaseNotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/feed', [CaseNotificationController::class, 'feed'])->name('notifications.feed');
    Route::post('/notifications/read-all', [CaseNotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [CaseNotificationController::class, 'read'])->whereNumber('notification')->name('notifications.read');
    Route::post('/notifications/{notification}/open', [CaseNotificationController::class, 'open'])->whereNumber('notification')->name('notifications.open');

    Route::resource('categories', CaseCategoryController::class);
    Route::get('/manage-ltia-packets', [AdminLtiaPacketController::class, 'index'])->name('admin.ltia-packets.index');
    Route::delete('/manage-ltia-packets/{managedPacket}', [AdminLtiaPacketController::class, 'destroy'])->withTrashed()->name('admin.ltia-packets.destroy');
    Route::post('/manage-ltia-packets/{managedPacket}/restore', [AdminLtiaPacketController::class, 'restore'])->withTrashed()->name('admin.ltia-packets.restore');
    Route::get('/manage-cases', [AdminCaseController::class, 'index'])->name('admin.cases.index');
    Route::delete('/manage-cases/{managedCase}', [AdminCaseController::class, 'destroy'])->withTrashed()->name('admin.cases.destroy');
    Route::post('/manage-cases/{managedCase}/restore', [AdminCaseController::class, 'restore'])->withTrashed()->name('admin.cases.restore');
    Route::resource('cases', CaseController::class);
    Route::get('/official-book', [OfficialBookController::class, 'index'])->name('official-book.index');
    Route::get('/official-book/export', [OfficialBookController::class, 'export'])->name('official-book.export');
    Route::get('/official-book/{registerCase}', [OfficialBookController::class, 'show'])->whereNumber('registerCase')->name('official-book.show');
    Route::put('/official-book/{registerCase}', [OfficialBookController::class, 'update'])->whereNumber('registerCase')->name('official-book.update');
    Route::get('/cases/{case}/open', [CaseController::class, 'open'])->name('cases.open');
    Route::post('/cases/{case}/documents', [CaseDocumentController::class, 'store'])->name('cases.documents.store');
    Route::get('/cases/{case}/document-draft', [CaseDocumentController::class, 'draft'])->name('cases.documents.draft');
    Route::scopeBindings()->group(function () {
        Route::get('/cases/{case}/documents/{document}', [CaseDocumentController::class, 'show'])->name('cases.documents.show');
        Route::post('/cases/{case}/documents/{document}/events', [CaseDocumentController::class, 'event'])->name('cases.documents.events');
        Route::post('/cases/{case}/documents/{document}/services', [CaseDocumentController::class, 'service'])->name('cases.documents.services');
        Route::get('/cases/{case}/documents/{document}/attachments/{event}', [CaseDocumentController::class, 'scan'])->name('cases.documents.scan');
        Route::post('/cases/{case}/documents/{document}/export', [CaseDocumentController::class, 'export'])->name('cases.documents.export');
    });
    Route::post('/cases/bulk-labels', [CaseController::class, 'bulkLabels'])->name('cases.bulk-labels');
    Route::post('/cases/archive-bulk', [CaseController::class, 'bulkArchive'])->name('cases.archive-bulk');
    Route::post('/cases/restore-bulk', [CaseController::class, 'bulkRestore'])->name('cases.restore-bulk');
    Route::post('/cases/{case}/archive', [CaseController::class, 'archive'])->name('cases.archive');
    Route::post('/cases/{case}/restore', [CaseController::class, 'restore'])->name('cases.restore');
    Route::post('/labels', [LabelController::class, 'store'])->name('labels.store');
    Route::patch('/labels/{label}', [LabelController::class, 'update'])->name('labels.update');
    Route::delete('/labels/{label}', [LabelController::class, 'destroy'])->name('labels.destroy');
    Route::post('/cases/{case}/unresolved', [CaseController::class, 'markUnresolved'])->name('cases.unresolved');
    Route::post('/cases/{case}/close', [CaseController::class, 'close'])->name('cases.close');
    Route::post('/cases/{case}/assessment', [CaseController::class, 'storeAssessment'])->name('cases.assessment.store');
    Route::post('/cases/{case}/referrals', [CaseReferralController::class, 'store'])->name('cases.referrals.store');
    Route::post('/cases/{case}/referrals/{referral}/complete', [CaseReferralController::class, 'complete'])
        ->scopeBindings()
        ->name('cases.referrals.complete');
    Route::post('/cases/{case}/certificates/review', [CaseCertificateController::class, 'review'])->name('cases.certificates.review');
    Route::post('/cases/{case}/certificates', [CaseCertificateController::class, 'store'])->name('cases.certificates.store');
    Route::get('/cases/{case}/certificates/{certificate}', [CaseCertificateController::class, 'show'])
        ->scopeBindings()
        ->name('cases.certificates.show');
    Route::post('/cases/{case}/certificates/{certificate}/approve', [CaseCertificateController::class, 'approve'])
        ->scopeBindings()
        ->name('cases.certificates.approve');
    Route::post('/cases/{case}/certificates/{certificate}/issue', [CaseCertificateController::class, 'issue'])
        ->scopeBindings()
        ->name('cases.certificates.issue');
    Route::put('/cases/{case}/certificates/{certificate}', [CaseCertificateController::class, 'update'])
        ->scopeBindings()
        ->name('cases.certificates.update');
    Route::post('/cases/{case}/certificates/{certificate}/print', [CaseCertificateController::class, 'print'])
        ->scopeBindings()
        ->name('cases.certificates.print');
    Route::post('/cases/{case}/certificates/{certificate}/pdf', [CaseCertificateController::class, 'savePdf'])
        ->scopeBindings()
        ->name('cases.certificates.pdf');
    Route::resource('hearings', HearingController::class);
    Route::patch('/hearings/{hearing}/status', [HearingController::class, 'updateStatus'])->name('hearings.status');
    Route::resource('resolutions', ResolutionController::class)->except(['destroy']);
    Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
    Route::post('/settings', [SettingController::class, 'store'])->name('settings.store');
    Route::get('/settings/document-templates', [DocumentTemplateController::class, 'index'])->name('settings.document-templates.index');
    Route::post('/settings/document-templates', [DocumentTemplateController::class, 'update'])->name('settings.document-templates.update');
    Route::post('/settings/document-templates/preview', [DocumentTemplateController::class, 'preview'])->name('settings.document-templates.preview');
    Route::get('/maintenance', [SystemMaintenanceController::class, 'index'])->name('maintenance.index');
    Route::post('/maintenance/backups', [SystemMaintenanceController::class, 'create'])->name('maintenance.backups.create');
    Route::post('/maintenance/pre-update-backup', [SystemMaintenanceController::class, 'createPreUpdate'])->name('maintenance.backups.pre-update');
    Route::post('/maintenance/backups/{backup}/verify', [SystemMaintenanceController::class, 'verify'])->name('maintenance.backups.verify');
    Route::post('/maintenance/backups/{backup}/restore', [SystemMaintenanceController::class, 'restore'])->name('maintenance.backups.restore');
    Route::post('/maintenance/integrity-check', [SystemMaintenanceController::class, 'runIntegrityCheck'])->name('maintenance.integrity-check');
    Route::post('/maintenance/settings', [SystemMaintenanceController::class, 'storeSettings'])->name('maintenance.settings.store');
    Route::post('/maintenance/external-folder', [SystemMaintenanceController::class, 'chooseExternalFolder'])->name('maintenance.external-folder');
    Route::post('/maintenance/open-backups', [SystemMaintenanceController::class, 'openLocation'])->name('maintenance.open-backups');
    Route::get('/profile', [UserController::class, 'profile'])->name('profile');
    Route::post('/profile', [UserController::class, 'updateProfile'])->name('profile.update');
    Route::get('/profile/password', [UserController::class, 'changePasswordForm'])->name('profile.password');
    Route::post('/profile/password', [UserController::class, 'updatePassword'])->name('profile.password.update');
    Route::resource('users', UserController::class);
    Route::post('/users/{user}/certificate-authorization', [UserController::class, 'toggleCertificateAuthorization'])
        ->name('users.certificate-authorization');
});
