<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use App\Services\CfaEligibilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function index(CfaEligibilityService $cfaEligibilityService): View
    {
        $user = Auth::user();
        $canManageSystemSettings = $user?->canAccess('manage_settings') ?? false;
        abort_unless($canManageSystemSettings || $user?->canManageCertificates(), 403);

        $cfaTemplates = collect(array_keys(CfaEligibilityService::TYPES))
            ->mapWithKeys(fn (string $type): array => [$type => $cfaEligibilityService->templateForType($type)])
            ->all();

        if (! $canManageSystemSettings) {
            $settings = SystemSetting::query()
                ->whereIn('key', [
                    'document_barangay_name',
                    'document_official_name',
                    'document_official_title',
                    'document_province',
                    'document_city',
                    'document_paper_size',
                ])
                ->pluck('value', 'key');
            $settings->put(
                'document_barangay_name',
                $settings->get('document_barangay_name') ?: SystemSetting::value('barangay_name', config('barangay.name')),
            );

            $cfaFormsApproved = $cfaEligibilityService->hasApprovedTemplate();
            $cfaAuthorizedSignatories = SystemSetting::value('cfa_authorized_signatories', '');
            $cfaPaperSize = SystemSetting::value('cfa_paper_size', 'A4');

            return view('settings.documents', compact(
                'settings',
                'cfaTemplates',
                'cfaFormsApproved',
                'cfaAuthorizedSignatories',
                'cfaPaperSize',
            ));
        }

        $settings = SystemSetting::orderBy('group')->orderBy('key')->get();
        $cfaFormsApproved = $cfaEligibilityService->hasApprovedTemplate();
        $cfaAuthorizedSignatories = SystemSetting::value('cfa_authorized_signatories', '');
        $cfaPaperSize = SystemSetting::value('cfa_paper_size', 'A4');

        return view('settings.index', compact(
            'settings',
            'cfaTemplates',
            'cfaFormsApproved',
            'cfaAuthorizedSignatories',
            'cfaPaperSize',
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user?->canAccess('manage_settings')) {
            abort_unless($user?->canManageCertificates(), 403);

            $templateRules = [];
            foreach (array_keys(CfaEligibilityService::TYPES) as $certificateType) {
                $templateRules['cfa_template_'.$certificateType] = ['nullable', 'string', 'max:30000'];
            }

            $validated = $request->validate([
                'document_barangay_name' => ['required', 'string', 'max:255'],
                'document_official_name' => ['required', 'string', 'max:255'],
                'document_official_title' => ['required', 'string', 'max:255'],
                'document_province' => ['nullable', 'string', 'max:255'],
                'document_city' => ['nullable', 'string', 'max:255'],
                'document_paper_size' => ['required', 'in:A4,Letter,Legal,Folio'],
                'cfa_forms_approved' => ['nullable', 'boolean'],
                'cfa_authorized_signatories' => ['nullable', 'string', 'max:2000'],
                'cfa_paper_size' => ['required', 'in:A4,Letter,Legal'],
            ] + $templateRules);
            $validated['cfa_forms_approved'] = (bool) ($validated['cfa_forms_approved'] ?? false);

            DB::transaction(function () use ($validated): void {
                foreach ($validated as $key => $value) {
                    SystemSetting::query()->updateOrCreate(
                        ['key' => $key],
                        ['group' => 'system', 'value' => $value],
                    );
                }
            });

            return redirect()->route('settings.index')->with('success', 'Document and CFA template settings saved.');
        }

        $templateRules = [];
        foreach (array_keys(CfaEligibilityService::TYPES) as $certificateType) {
            $templateRules['cfa_template_'.$certificateType] = ['nullable', 'string', 'max:30000'];
        }

        $validated = $request->validate([
            'barangay_name' => ['required', 'string', 'max:255'],
            'barangay_address' => ['nullable', 'string', 'max:255'],
            'barangay_contact' => ['nullable', 'string', 'max:50'],
            'barangay_email' => ['nullable', 'email', 'max:255'],
            'cfa_forms_approved' => ['nullable', 'boolean'],
            'cfa_authorized_signatories' => ['nullable', 'string', 'max:2000'],
            'cfa_paper_size' => ['required', 'in:A4,Letter,Legal'],
            'document_official_name' => ['nullable', 'string', 'max:255'],
            'document_official_title' => ['nullable', 'string', 'max:255'],
            'document_barangay_name' => ['nullable', 'string', 'max:255'],
            'document_province' => ['nullable', 'string', 'max:255'],
            'document_city' => ['nullable', 'string', 'max:255'],
            'document_paper_size' => ['nullable', 'in:A4,Letter,Legal,Folio'],
            'kp_non_working_days' => ['sometimes', 'nullable', 'string', 'max:4000', function (string $attribute, mixed $value, \Closure $fail): void {
                foreach (preg_split('/[\s,]+/', $value, flags: PREG_SPLIT_NO_EMPTY) as $date) {
                    if (! Validator::make(['date' => $date], ['date' => 'date_format:Y-m-d'])->passes()) {
                        $fail('Use YYYY-MM-DD for each non-working day.');

                        return;
                    }
                }
            }],
        ] + $templateRules);
        $validated['cfa_forms_approved'] = (bool) ($validated['cfa_forms_approved'] ?? false);

        DB::transaction(function () use ($validated): void {
            foreach ($validated as $key => $value) {
                SystemSetting::query()->updateOrCreate(
                    ['key' => $key],
                    ['group' => 'system', 'value' => $value],
                );
            }
        });

        return redirect()->route('settings.index')->with('success', 'System settings updated successfully.');
    }
}
