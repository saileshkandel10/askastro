<?php
namespace App\Modules\Courses\Models;
use Illuminate\Database\Eloquent\Model;
class CourseLessonProgress extends Model
{
    protected $fillable = ['enrollment_id','lesson_id','user_id','course_id','status','last_position_seconds','completed_at'];
    protected function casts(): array { return ['last_position_seconds'=>'integer','completed_at'=>'datetime']; }
    public function enrollment(){return $this->belongsTo(CourseEnrollment::class,'enrollment_id');}
    public function lesson(){return $this->belongsTo(CourseLesson::class,'lesson_id');}
}
