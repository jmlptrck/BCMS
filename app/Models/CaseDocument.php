<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CaseDocument extends Model
{
    protected $fillable = ['case_id', 'hearing_id', 'party_id', 'type', 'revision', 'status', 'snapshot', 'html', 'prepared_by'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    public function revisionSeriesKey(): string
    {
        return json_encode([
            $this->type,
            $this->hearing_id,
            $this->party_id,
            $this->type === 'return' ? ($this->snapshot['service']['id'] ?? null) : null,
        ], JSON_THROW_ON_ERROR);
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(CaseModel::class, 'case_id');
    }
}
