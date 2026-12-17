<?php
namespace App\Modules\Courses\Models;
use Illuminate\Database\Eloquent\Model;
class CourseInstructorDocument extends Model
{
    protected $fillable = ['instructor_id','type','disk','path','original_name','mime','size_bytes','status'];
    protected function casts(): array { return ['size_bytes'=>'integer']; }
    public function instructor(){return $this->belongsTo(CourseInstructor::class,'instructor_id');}
}
