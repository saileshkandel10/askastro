<?php
namespace App\Modules\Cms\Models;
use App\Modules\Cms\Models\Concerns\Localized;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
class CmsPage extends Model {
 use Localized;
 protected $fillable=['slug','page_type','title_en','title_ne','title_hi','body_en','body_ne','body_hi','meta_title_en','meta_title_ne','meta_title_hi','meta_description_en','meta_description_ne','meta_description_hi','status','is_system','needs_legal_review','canonical_url','og_image','robots','faq_items','sort_order','created_by','updated_by','published_by','published_at'];
 protected function casts(): array { return ['is_system'=>'boolean','needs_legal_review'=>'boolean','faq_items'=>'array','published_at'=>'datetime']; }
 public function versions(){return $this->hasMany(CmsPageVersion::class,'cms_page_id')->orderByDesc('version');} public function scopePublished($q){return $q->where('status','published');}
}
