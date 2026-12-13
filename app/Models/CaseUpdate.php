<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CaseUpdate extends Model
{
    public const COMPLAINT_ACCEPTED = 'complaint_accepted';

    public const COMPLAINT_REJECTED = 'complaint_rejected';

    protected $table = 'case_updates';

    protected $fillable = ['case_id', 'user_id', 'message', 'type'];

    public function case(): BelongsTo
    {
        return $this->belongsTo(CaseModel::class, 'case_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
