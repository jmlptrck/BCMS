<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CaseUpdate extends Model
{
    public const AUTHENTICATED = 'authenticated';

    public const AUTHENTICATION_RETURNED = 'authentication_returned';

    public const CLOSED_CASE_CORRECTION = 'closed_case_correction';

    public const COMPLAINT_ACCEPTED = 'complaint_accepted';

    public const COMPLAINT_REJECTED = 'complaint_rejected';

    private const REVIEWABLE_TYPES = [
        'created', 'case', 'status', 'assessment', 'hearing', 'resolution', 'outcome',
        'referral', 'certificate', 'document', 'service', 'closure', 'archive',
        self::CLOSED_CASE_CORRECTION,
    ];

    protected $table = 'case_updates';

    protected $fillable = ['case_id', 'user_id', 'message', 'type'];

    protected static function booted(): void
    {
        static::creating(function (CaseUpdate $update): void {
            $update->requires_captain_review = in_array($update->type, self::REVIEWABLE_TYPES, true);
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'requires_captain_review' => 'boolean',
            'reviewed_through_update_id' => 'integer',
        ];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(CaseModel::class, 'case_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function authenticationDecision(): HasOne
    {
        return $this->hasOne(self::class, 'reviewed_through_update_id');
    }
}
