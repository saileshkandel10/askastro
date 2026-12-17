<?php
namespace App\Modules\Shop\Models;
use Illuminate\Database\Eloquent\Model;
/** Minimal coupon model; Phase 10 extends (campaigns, targeting). */
class Coupon extends Model
{
    protected $fillable=['code','type','value_paisa','percent_bps','min_spend_paisa','max_discount_paisa','starts_at','expires_at','usage_limit','per_user_limit','used_count','is_active','description','scopes','first_time_only','country_code','currency','eligible_user_ids','campaign','stackable'];
    protected function casts(): array { return ['value_paisa'=>'integer','percent_bps'=>'integer','min_spend_paisa'=>'integer','max_discount_paisa'=>'integer','starts_at'=>'datetime','expires_at'=>'datetime','usage_limit'=>'integer','per_user_limit'=>'integer','used_count'=>'integer','is_active'=>'boolean','scopes'=>'array','eligible_user_ids'=>'array','first_time_only'=>'boolean','stackable'=>'boolean']; }
    public function redemptions(){return $this->hasMany(CouponRedemption::class,'coupon_id');}
}
