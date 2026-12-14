<?php

namespace App\Modules\Localization\Models;

use Database\Factories\TranslationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Translation extends Model
{
    /** @use HasFactory<TranslationFactory> */
    use HasFactory;

    protected $fillable = ['locale', 'group', 'key', 'value'];

    protected static function newFactory(): TranslationFactory
    {
        return TranslationFactory::new();
    }
}
