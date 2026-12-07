<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MediationSession extends Model
{
    protected $table = 'mediation_sessions';

    protected $fillable = ['case_id', 'hearing_type', 'title', 'scheduled_at', 'location', 'notes', 'status', 'created_by'];

    protected $casts = [
        'scheduled_at' => 'datetime',
    ];

    public function getTitleAttribute($value): string
    {
        return $this->case?->category?->name ?: ($value ?: 'General complaint');
    }

    public function displayStatus(): string
    {
        return $this->status === 'Completed'
            ? $this->case?->recordedOutcomeLabel() ?? 'Awaiting outcome'
            : $this->status;
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(CaseModel::class, 'case_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'session_members')
            ->withPivot('attendance_status', 'role_name')
            ->withTimestamps();
    }
}
