<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class AnnualCasePresentation extends Model
{
    use SoftDeletes;

    protected $fillable = ['assessment_year', 'title', 'performance_highlights', 'snapshot', 'prepared_by'];

    protected function casts(): array
    {
        return ['assessment_year' => 'integer', 'snapshot' => 'array'];
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }
}
