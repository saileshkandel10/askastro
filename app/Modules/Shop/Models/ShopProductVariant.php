<?php
namespace App\Modules\Shop\Models;
use App\Modules\Shop\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;
class ShopProductVariant extends Model
{
    use Localized;
    protected $fillable=['product_id','sku','name_en','name_ne','name_hi','price_paisa','compare_price_paisa','stock_quantity','reserved_quantity','low_stock_threshold','weight_grams','is_active','sort_order'];
    protected function casts(): array { return ['price_paisa'=>'integer','compare_price_paisa'=>'integer','stock_quantity'=>'integer','reserved_quantity'=>'integer','low_stock_threshold'=>'integer','weight_grams'=>'integer','is_active'=>'boolean','sort_order'=>'integer']; }
    public function product(){return $this->belongsTo(ShopProduct::class,'product_id');}
    public function inventoryLogs(){return $this->hasMany(ShopInventoryLog::class,'variant_id');}
    public function availableQuantity(): int { return max(0,$this->stock_quantity-$this->reserved_quantity); }
}
