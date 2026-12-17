<?php
namespace App\Modules\Shop\Models;
use App\Models\User;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\Payment;
use Illuminate\Database\Eloquent\Model;
class ShopOrder extends Model
{
    public const STATUSES=['pending_payment','confirmed','processing','shipped','delivered','cancelled','returned','refunded'];
    protected $fillable=['uuid','reference','customer_id','status','payment_method','payment_status','currency','subtotal_paisa','discount_paisa','shipping_paisa','total_paisa','refunded_paisa','coupon_id','coupon_code','recipient_name','phone','province','district','municipality','ward','street','delivery_note','payment_id','invoice_id','reservation_expires_at','paid_at','confirmed_at','delivered_at','cancelled_at','cancellation_reason','idempotency_key','metadata'];
    protected function casts(): array { return ['subtotal_paisa'=>'integer','discount_paisa'=>'integer','shipping_paisa'=>'integer','total_paisa'=>'integer','refunded_paisa'=>'integer','reservation_expires_at'=>'datetime','paid_at'=>'datetime','confirmed_at'=>'datetime','delivered_at'=>'datetime','cancelled_at'=>'datetime','metadata'=>'array']; }
    public function customer(){return $this->belongsTo(User::class,'customer_id');}
    public function items(){return $this->hasMany(ShopOrderItem::class,'order_id');}
    public function subOrders(){return $this->hasMany(ShopSubOrder::class,'order_id');}
    public function events(){return $this->hasMany(ShopOrderEvent::class,'order_id')->orderBy('id');}
    public function reservations(){return $this->hasMany(ShopStockReservation::class,'order_id');}
    public function returns(){return $this->hasMany(ShopReturn::class,'order_id');}
    public function refunds(){return $this->hasMany(ShopOrderRefund::class,'order_id');}
    public function coupon(){return $this->belongsTo(Coupon::class,'coupon_id');}
    public function payment(){return $this->belongsTo(Payment::class,'payment_id');}
    public function invoice(){return $this->belongsTo(Invoice::class,'invoice_id');}
}
