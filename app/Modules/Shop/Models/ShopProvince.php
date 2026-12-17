<?php
namespace App\Modules\Shop\Models;
use App\Modules\Shop\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;
class ShopProvince extends Model
{
    use Localized;
    protected $fillable = ['slug','name_en','name_ne','name_hi','sort_order','is_active'];
    protected function casts(): array { return ['sort_order'=>'integer','is_active'=>'boolean']; }
}
