<?php
namespace App\Modules\Shop\Models;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
class CouponRedemption extends Model
{
    protected $fillable=['coupon_id','user_id','shop_order_id','discount_paisa','status','scope','reference_type','reference_id','gross_paisa','coupon_code'];
    protected function casts(): array { return ['discount_paisa'=>'integer','gross_paisa'=>'integer']; }
    public function coupon(){return $this->belongsTo(Coupon::class,'coupon_id');}
    public function user(){return $this->belongsTo(User::class);}
    public function order(){return $this->belongsTo(ShopOrder::class,'shop_order_id');}
}
