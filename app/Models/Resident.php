<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Resident extends Model
{
    protected $fillable = [
        'full_name',
        'address',
        'barangay',
        'purok',
        'contact_number',
        'birth_date',
        'gender',
        'remarks',
        'status',
    ];

    protected $casts = [
        'birth_date' => 'date',
    ];

    public function complainantCases(): HasMany
    {
        return $this->hasMany(CaseModel::class, 'complainant_id');
    }

    public function respondentCases(): BelongsToMany
    {
        return $this->belongsToMany(CaseModel::class, 'case_respondents', 'resident_id', 'case_id');
    }

    public function caseParties(): HasMany
    {
        return $this->hasMany(CaseParty::class, 'resident_id');
    }
}
