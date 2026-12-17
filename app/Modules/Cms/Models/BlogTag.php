<?php
namespace App\Modules\Cms\Models;

use Illuminate\Database\Eloquent\Model;
class BlogTag extends Model {
 
 protected $fillable=['slug','name'];
 protected function casts(): array { return []; }
 public function posts(){return $this->belongsToMany(BlogPost::class,'blog_post_tag','blog_tag_id','blog_post_id');}
}
