<?php
namespace App\Modules\Cms\Models;
use App\Modules\Cms\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;
class HomepageBanner extends Model {
 use Localized;
 protected $fillable=['placement','section_key','title_en','title_ne','title_hi','body_en','body_ne','body_hi','cta_label_en','cta_label_ne','cta_label_hi','cta_url','image','is_visible','sort_order','starts_at','ends_at'];
 protected function casts(): array { return ['is_visible'=>'boolean','starts_at'=>'datetime','ends_at'=>'datetime']; }
 public function scopeActive($q){return $q->where('is_visible',true)->where(fn($w)=>$w->whereNull('starts_at')->orWhere('starts_at','<=',now()))->where(fn($w)=>$w->whereNull('ends_at')->orWhere('ends_at','>=',now()))->orderBy('sort_order')->orderBy('id');}
}
