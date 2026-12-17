<?php
namespace App\Modules\Marketing\Models;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Model;
class Membership extends Model {
 
 protected $fillable=['uuid','user_id','plan_id','status','starts_at','ends_at','cancelled_at','auto_renew','price_snapshot_paisa','discount_paisa','coupon_code','benefits_snapshot','payment_reference','journal_entry_id','expiry_notified_at'];
 protected function casts(): array { return ['starts_at'=>'datetime','ends_at'=>'datetime','cancelled_at'=>'datetime','expiry_notified_at'=>'datetime','auto_renew'=>'boolean','benefits_snapshot'=>'array','price_snapshot_paisa'=>'integer','discount_paisa'=>'integer']; }
 protected static function booted():void{static::creating(fn($m)=>$m->uuid??=(string)Str::uuid());} public function user(){return $this->belongsTo(User::class);} public function plan(){return $this->belongsTo(MembershipPlan::class,'plan_id');} public function isCurrentlyActive():bool{return in_array($this->status,['active','cancelled'],true)&&$this->starts_at->lte(now())&&$this->ends_at->gt(now());} public function benefit(string $k,$d=null){return data_get($this->benefits_snapshot??$this->plan?->benefits??[],$k,$d);}
}
