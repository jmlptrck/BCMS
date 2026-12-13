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
        return self::seriesKey($this->type, $this->hearing_id, $this->party_id, $this->snapshot['service']['id'] ?? null);
    }

    public static function seriesKey(string $type, ?int $hearing = null, ?int $party = null, ?int $service = null): string
    {
        return json_encode([$type, $hearing, $party, $type === 'return' ? $service : null], JSON_THROW_ON_ERROR);
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(CaseModel::class, 'case_id');
    }
}
