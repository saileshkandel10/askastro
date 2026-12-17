<?php
namespace App\Modules\Shop\Models;
use App\Modules\Shop\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;
class ShopCategory extends Model
{
    use Localized;
    public function products(){return $this->hasMany(ShopProduct::class,'category_id');}
    protected $fillable = ['slug','name_en','name_ne','name_hi','description_en','description_ne','description_hi','icon','commission_percent_bps','sort_order','is_active'];
    protected function casts(): array { return ['commission_percent_bps'=>'integer','sort_order'=>'integer','is_active'=>'boolean']; }
}
