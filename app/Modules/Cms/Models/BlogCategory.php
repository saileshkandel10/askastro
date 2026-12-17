<?php
namespace App\Modules\Cms\Models;
use App\Modules\Cms\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;
class BlogCategory extends Model {
 use Localized;
 protected $fillable=['slug','name_en','name_ne','name_hi','description_en','description_ne','description_hi','is_active','sort_order'];
 protected function casts(): array { return ['is_active'=>'boolean']; }
 public function posts(){return $this->hasMany(BlogPost::class,'category_id');}
}
