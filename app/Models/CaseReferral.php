<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CaseReferral extends Model
{
    protected $fillable = [
        'case_id',
        'receiving_office',
        'referral_date',
        'reference_number',
        'remarks',
        'status',
        'recorded_by',
        'completed_by',
        'completed_at',
    ];

    protected $casts = [
        'referral_date' => 'date',
        'completed_at' => 'datetime',
    ];

    public function case(): BelongsTo
    {
        return $this->belongsTo(CaseModel::class, 'case_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
