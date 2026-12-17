<?php
namespace App\Modules\Shop\Models;
use App\Modules\Finance\Models\AstrologerEarning;
use Illuminate\Database\Eloquent\Model;
class ShopSubOrder extends Model
{
    public const STATUSES=['pending','confirmed','processing','shipped','delivered','cancelled','returned'];
    protected $fillable=['uuid','reference','order_id','vendor_id','status','subtotal_paisa','shipping_share_paisa','commission_paisa','vendor_net_paisa','refunded_paisa','carrier','tracking_number','tracking_url','shipped_at','delivered_at','cancelled_at','earning_id','metadata'];
    protected function casts(): array { return ['subtotal_paisa'=>'integer','shipping_share_paisa'=>'integer','commission_paisa'=>'integer','vendor_net_paisa'=>'integer','refunded_paisa'=>'integer','shipped_at'=>'datetime','delivered_at'=>'datetime','cancelled_at'=>'datetime','metadata'=>'array']; }
    public function order(){return $this->belongsTo(ShopOrder::class,'order_id');}
    public function vendor(){return $this->belongsTo(ShopVendor::class,'vendor_id');}
    public function items(){return $this->hasMany(ShopOrderItem::class,'sub_order_id');}
    public function earning(){return $this->belongsTo(AstrologerEarning::class,'earning_id');}
}
