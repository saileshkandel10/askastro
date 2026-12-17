<?php
namespace App\Modules\Shop\Models;
use Illuminate\Database\Eloquent\Model;
class ShopOrderItem extends Model
{
    protected $fillable=['order_id','sub_order_id','vendor_id','product_id','variant_id','product_name_snapshot','variant_name_snapshot','sku_snapshot','unit_price_paisa','quantity','line_total_paisa','discount_paisa','commission_percent_bps','commission_scope','commission_paisa','vendor_net_paisa','refunded_quantity','refunded_paisa'];
    protected function casts(): array { return ['unit_price_paisa'=>'integer','quantity'=>'integer','line_total_paisa'=>'integer','discount_paisa'=>'integer','commission_percent_bps'=>'integer','commission_paisa'=>'integer','vendor_net_paisa'=>'integer','refunded_quantity'=>'integer','refunded_paisa'=>'integer']; }
    public function order(){return $this->belongsTo(ShopOrder::class,'order_id');}
    public function subOrder(){return $this->belongsTo(ShopSubOrder::class,'sub_order_id');}
    public function vendor(){return $this->belongsTo(ShopVendor::class,'vendor_id');}
    public function product(){return $this->belongsTo(ShopProduct::class,'product_id');}
    public function variant(){return $this->belongsTo(ShopProductVariant::class,'variant_id');}
    /** Net (after allocated discount) value of one unit, for refund math. */
    public function netLinePaisa(): int { return $this->line_total_paisa-$this->discount_paisa; }
}
