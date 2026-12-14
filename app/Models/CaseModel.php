<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class CaseModel extends Model
{
    use SoftDeletes;

    public const ACCEPTED = 'Accepted';

    public const REJECTED = 'Rejected';

    protected $table = 'cases';

    protected $fillable = [
        'case_number',
        'title',
        'complainant_id',
        'complainant_name',
        'respondent_name',
        'complainant_contact',
        'respondent_contact',
        'category_id',
        'status',
        'incident_date',
        'complaint_date',
        'incident_location',
        'complaint_description',
        'requested_relief',
        'initial_actions',
        'supporting_document_path',
        'created_by',
        'assigned_to',
        'resolution_required',
        'case_outcome',
        'received_at',
        'archived_at',
        'archived_by',
        'closed_at',
        'closed_by',
        'closure_reason',
        'official_register',
    ];

    protected $casts = [
        'incident_date' => 'date',
        'complaint_date' => 'date',
        'received_at' => 'datetime',
        'archived_at' => 'datetime',
        'closed_at' => 'datetime',
        'approval_reviewed_at' => 'datetime',
        'approval_checklist' => 'array',
        'official_register' => 'array',
    ];

    protected $attributes = [
        'status' => 'Received',
        'case_outcome' => 'Pending',
    ];

    public function complainant(): BelongsTo
    {
        return $this->belongsTo(Resident::class, 'complainant_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CaseCategory::class, 'category_id');
    }

    public function respondents(): BelongsToMany
    {
        return $this->belongsToMany(Resident::class, 'case_respondents', 'case_id', 'resident_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvalReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approval_reviewed_by');
    }

    public function isRejected(): bool
    {
        return $this->approval_status === self::REJECTED;
    }

    public function permitsCaseProcessing(): bool
    {
        return ! $this->isRejected();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(CaseUpdate::class, 'case_id');
    }

    public function mediationSessions(): HasMany
    {
        return $this->hasMany(MediationSession::class, 'case_id');
    }

    public function resolution(): HasOne
    {
        return $this->hasOne(Resolution::class, 'case_id');
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(CaseAssessment::class, 'case_id');
    }

    public function outcomes(): HasMany
    {
        return $this->hasMany(CaseOutcome::class, 'case_id');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(CaseReferral::class, 'case_id');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(CaseCertificate::class, 'case_id');
    }

    public function parties(): HasMany
    {
        return $this->hasMany(CaseParty::class, 'case_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CaseDocument::class, 'case_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function archiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class, 'case_labels', 'case_id', 'label_id')
            ->withPivot(['assigned_by'])
            ->withTimestamps();
    }

    public static function generateCaseNumber(): string
    {
        $year = Carbon::now()->format('Y');
        $prefix = "BRJ-{$year}-";
        $suffixStart = strlen($prefix) + 1;
        $highest = static::withTrashed()
            ->where('case_number', 'like', $prefix.'%')
            ->whereRaw("substr(case_number, ?) NOT GLOB '*[^0-9]*'", [$suffixStart])
            ->selectRaw('MAX(CAST(substr(case_number, ?) AS INTEGER)) AS highest', [$suffixStart])
            ->value('highest');

        return sprintf('%s%04d', $prefix, (int) $highest + 1);
    }

    public function getComplainantDisplayNameAttribute(): string
    {
        return $this->complainant_name ?: ($this->complainant?->full_name ?? 'Not recorded');
    }

    public function getRespondentDisplayNameAttribute(): string
    {
        return $this->respondent_name ?: ($this->respondents->pluck('full_name')->implode(', ') ?: 'Not recorded');
    }

    public function getCalendarColorAttribute(): string
    {
        return match ($this->status) {
            'Received', 'Pending', 'Under Assessment' => '#64748B',
            'Scheduled', 'Pending Mediation', 'Pending Conciliation' => '#2563EB',
            'Settled', 'Resolved' => '#16A34A',
            'Unresolved' => '#DC2626',
            'Referred' => '#9333EA',
            'Closed', 'Archived' => '#374151',
            default => '#D97706',
        };
    }

    public function recordedOutcomeLabel(): ?string
    {
        if ($this->resolution?->successful_settlement
            || in_array($this->case_outcome, ['Settled', 'Resolved'], true)
            || in_array($this->status, ['Settled', 'Resolved'], true)) {
            return 'Resolved';
        }

        if ($this->resolution?->successful_settlement === false
            || $this->case_outcome === 'Unresolved' || $this->status === 'Unresolved'
            || $this->outcomes->isNotEmpty()) {
            return 'Unresolved';
        }

        return null;
    }

    public function scopeWithRecordedOutcome(Builder $query, string $outcome): Builder
    {
        if ($outcome === 'Resolved') {
            return $query->where(fn (Builder $q) => $q->whereHas('resolution', fn (Builder $r) => $r->where('successful_settlement', true))
                ->orWhereIn('case_outcome', ['Settled', 'Resolved'])->orWhereIn('status', ['Settled', 'Resolved']));
        }

        return $query->whereDoesntHave('resolution', fn (Builder $r) => $r->where('successful_settlement', true))
            ->where(fn (Builder $q) => $q->whereNull('case_outcome')->orWhereNotIn('case_outcome', ['Settled', 'Resolved']))
            ->where(fn (Builder $q) => $q->whereNull('status')->orWhereNotIn('status', ['Settled', 'Resolved']))
            ->where(fn (Builder $q) => $q->whereHas('resolution', fn (Builder $r) => $r->where('successful_settlement', false))
                ->orWhere('case_outcome', 'Unresolved')->orWhere('status', 'Unresolved')->orWhereHas('outcomes'));
    }

    public function getStatusColorAttribute(): string
    {
        return config('barangay.statuses.'.($this->status ?? 'Pending'), '#6B7280');
    }
}
