<?php

namespace App\Modules\Settings\Models;

use Database\Factories\SettingGroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SettingGroup extends Model
{
    /** @use HasFactory<SettingGroupFactory> */
    use HasFactory;

    protected $fillable = ['key', 'name', 'description', 'sort_order'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    protected static function newFactory(): SettingGroupFactory
    {
        return SettingGroupFactory::new();
    }

    public function settings(): HasMany
    {
        return $this->hasMany(Setting::class)->orderBy('sort_order')->orderBy('key');
    }
}
