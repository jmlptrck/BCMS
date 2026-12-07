<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Label extends Model
{
    protected $fillable = ['name', 'color', 'created_by'];

    public function cases(): BelongsToMany
    {
        return $this->belongsToMany(CaseModel::class, 'case_labels', 'label_id', 'case_id')
            ->withPivot(['assigned_by'])
            ->withTimestamps();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
