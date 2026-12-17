<?php
namespace App\Modules\Shop\Models;
use Illuminate\Database\Eloquent\Model;
class ShopReturn extends Model
{
    public function order(){return $this->belongsTo(ShopOrder::class,'order_id');}
    protected $fillable=['uuid','order_id','customer_id','reason','status','items','refund_paisa','reviewed_by','reviewed_at','resolution_note','received_at'];
    protected function casts(): array { return ['items'=>'array','refund_paisa'=>'integer','reviewed_at'=>'datetime','received_at'=>'datetime']; }
}
