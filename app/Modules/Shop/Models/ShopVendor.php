<?php
namespace App\Modules\Shop\Models;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
class ShopVendor extends Model
{
    public const STATUSES = ['draft','submitted','under_review','needs_correction','approved','rejected','suspended'];
    protected $fillable = ['user_id','status','shop_name','slug','description','contact_email','contact_phone','province','district','municipality','ward','street','payout_method','payout_details','commission_percent_bps','terms_accepted_at','terms_version','submitted_at','reviewed_by','reviewed_at','review_reason','suspended_at'];
    protected $hidden = ['payout_details'];
    protected function casts(): array { return ['payout_details'=>'encrypted','commission_percent_bps'=>'integer','terms_accepted_at'=>'datetime','submitted_at'=>'datetime','reviewed_at'=>'datetime','suspended_at'=>'datetime']; }
    public function user(){return $this->belongsTo(User::class);}
    public function documents(){return $this->hasMany(ShopVendorDocument::class,'vendor_id');}
    public function products(){return $this->hasMany(ShopProduct::class,'vendor_id');}
    public function subOrders(){return $this->hasMany(ShopSubOrder::class,'vendor_id');}
    public function isApproved(): bool { return $this->status==='approved'; }
    public function maskedPayoutDetails(): ?string
    {
        $v=$this->payout_details; if(!$v) return null;
        return str_repeat('*',max(0,mb_strlen($v)-4)).mb_substr($v,-4);
    }
}
