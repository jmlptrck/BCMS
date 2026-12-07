<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CaseAssessment extends Model
{
    protected $fillable = [
        'case_id',
        'eligible_for_kp',
        'proper_venue',
        'assessment_result',
        'assessment_date',
        'assessed_by',
        'remarks',
        'referral_reason',
        'supporting_document_path',
    ];

    protected function casts(): array
    {
        return [
            'eligible_for_kp' => 'boolean',
            'proper_venue' => 'boolean',
            'assessment_date' => 'date',
        ];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(CaseModel::class, 'case_id');
    }

    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }
}
