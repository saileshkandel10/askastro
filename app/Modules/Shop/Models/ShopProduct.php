<?php
namespace App\Modules\Shop\Models;
use App\Modules\Shop\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;
class ShopProduct extends Model
{
    use Localized;
    public const STATUSES=['draft','pending','approved','rejected','published','archived'];
    protected $fillable=['vendor_id','category_id','slug','name_en','name_ne','name_hi','description_en','description_ne','description_hi','disclaimer_en','disclaimer_ne','disclaimer_hi','status','moderation_reason','reviewed_by','reviewed_at','published_at','seo_title','seo_description','sort_order'];
    protected function casts(): array { return ['sort_order'=>'integer','reviewed_at'=>'datetime','published_at'=>'datetime']; }
    public function vendor(){return $this->belongsTo(ShopVendor::class,'vendor_id');}
    public function category(){return $this->belongsTo(ShopCategory::class,'category_id');}
    public function variants(){return $this->hasMany(ShopProductVariant::class,'product_id')->orderBy('sort_order');}
    public function images(){return $this->hasMany(ShopProductImage::class,'product_id')->orderBy('sort_order');}
    public function localizedDisclaimer(?string $locale=null): ?string { return $this->localized('disclaimer',$locale); }
    /** Publicly visible only when published by an approved vendor. */
    public function scopePublished($q){ return $q->where('status','published')->whereHas('vendor',fn($v)=>$v->where('status','approved')); }
}
