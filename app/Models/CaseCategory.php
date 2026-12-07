<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CaseCategory extends Model
{
    protected $table = 'case_categories';

    protected $fillable = ['name', 'description', 'is_active', 'sort_order'];

    public function cases(): HasMany
    {
        return $this->hasMany(CaseModel::class, 'category_id');
    }
}
