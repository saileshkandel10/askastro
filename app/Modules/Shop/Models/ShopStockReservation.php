<?php
namespace App\Modules\Shop\Models;
use Illuminate\Database\Eloquent\Model;
class ShopStockReservation extends Model
{
    public function order(){return $this->belongsTo(ShopOrder::class,'order_id');}
    public function variant(){return $this->belongsTo(ShopProductVariant::class,'variant_id');}
    protected $fillable=['order_id','variant_id','quantity','status','expires_at'];
    protected function casts(): array { return ['quantity'=>'integer','expires_at'=>'datetime']; }
}
