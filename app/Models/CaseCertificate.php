<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CaseCertificate extends Model
{
    protected $fillable = [
        'case_id',
        'template_snapshot',
        'rendered_text',
        'status',
        'eligibility_verified',
        'eligibility_verified_by',
        'eligibility_verified_at',
        'prepared_by',
        'prepared_at',
        'approved_by',
        'approved_at',
        'issued_by',
        'issued_at',
    ];

    protected $casts = [
        'eligibility_verified' => 'boolean',
        'eligibility_verified_at' => 'datetime',
        'prepared_at' => 'datetime',
        'approved_at' => 'datetime',
        'issued_at' => 'datetime',
    ];

    public function case(): BelongsTo
    {
        return $this->belongsTo(CaseModel::class, 'case_id');
    }

    public function eligibilityVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'eligibility_verified_by');
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
