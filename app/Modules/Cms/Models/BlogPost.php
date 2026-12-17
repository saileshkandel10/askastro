<?php
namespace App\Modules\Cms\Models;
use App\Modules\Cms\Models\Concerns\Localized;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
class BlogPost extends Model {
 use Localized;
 protected $fillable=['slug','category_id','author_id','title_en','title_ne','title_hi','excerpt_en','excerpt_ne','excerpt_hi','body_en','body_ne','body_hi','meta_title_en','meta_title_ne','meta_title_hi','meta_description_en','meta_description_ne','meta_description_hi','status','featured_image','canonical_url','robots','published_at','scheduled_at','reviewed_by','review_note','views'];
 protected function casts(): array { return ['published_at'=>'datetime','scheduled_at'=>'datetime','views'=>'integer']; }
 public function category(){return $this->belongsTo(BlogCategory::class,'category_id');} public function author(){return $this->belongsTo(User::class,'author_id');} public function tags(){return $this->belongsToMany(BlogTag::class,'blog_post_tag','blog_post_id','blog_tag_id');} public function scopePublic($q){return $q->where(function($w){$w->where('status','published')->orWhere(fn($s)=>$s->where('status','scheduled')->where('scheduled_at','<=',now()));})->where(fn($w)=>$w->whereNull('published_at')->orWhere('published_at','<=',now()));} public function isPublic():bool{return in_array($this->status,['published','scheduled'],true)&&(!$this->scheduled_at||$this->scheduled_at->lte(now()))&&(!$this->published_at||$this->published_at->lte(now()));}
}
