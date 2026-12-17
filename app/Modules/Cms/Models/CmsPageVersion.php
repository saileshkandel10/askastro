<?php
namespace App\Modules\Cms\Models;

use Illuminate\Database\Eloquent\Model;
class CmsPageVersion extends Model {
 
 protected $fillable=['cms_page_id','version','snapshot','created_by'];
 protected function casts(): array { return ['snapshot'=>'array']; }
 public function page(){return $this->belongsTo(CmsPage::class,'cms_page_id');}
}
