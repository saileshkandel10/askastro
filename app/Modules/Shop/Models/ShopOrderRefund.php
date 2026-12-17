<?php
namespace App\Modules\Shop\Models;
use Illuminate\Database\Eloquent\Model;
class ShopOrderRefund extends Model
{
    public function order(){return $this->belongsTo(ShopOrder::class,'order_id');}
    protected $fillable=['uuid','order_id','return_id','amount_paisa','reason','breakdown','idempotency_key','created_by'];
    protected function casts(): array { return ['amount_paisa'=>'integer','breakdown'=>'array']; }
}
