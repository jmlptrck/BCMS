<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class SystemSetting extends Model
{
    protected $table = 'system_settings';

    protected $fillable = ['group', 'key', 'value'];

    public static function value(string $key, $default = null)
    {
        if (! Schema::hasTable('system_settings')) {
            return $default;
        }

        $setting = static::query()->where('key', $key)->first();

        return $setting ? $setting->value : $default;
    }

    public static function setDefaults(): void
    {
        if (! Schema::hasTable('system_settings')) {
            return;
        }

        foreach (config('barangay.defaults', []) as $key => $value) {
            static::query()->firstOrCreate([
                'key' => $key,
            ], [
                'group' => 'system',
                'value' => $value,
            ]);
        }
    }
}
