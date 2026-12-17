<?php
namespace App\Modules\Shop\Models;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
class ShopCart extends Model
{
    protected $fillable=['user_id','guest_token','coupon_code','expires_at'];
    protected function casts(): array { return ['expires_at'=>'datetime']; }
    public function user(){return $this->belongsTo(User::class);}
    public function items(){return $this->hasMany(ShopCartItem::class,'cart_id');}
}
