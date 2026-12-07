<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Resolution extends Model
{
    protected $fillable = [
        'case_id',
        'settlement_agreement',
        'final_resolution',
        'signed_document_path',
        'settlement_date',
        'successful_settlement',
        'referral_details',
        'unresolved_reason',
        'remarks',
        'recorded_by',
    ];

    protected $casts = [
        'settlement_date' => 'date',
        'successful_settlement' => 'boolean',
    ];

    public function case(): BelongsTo
    {
        return $this->belongsTo(CaseModel::class, 'case_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
