<?php
namespace App\Modules\Courses\Models;
use Illuminate\Database\Eloquent\Model;
class CourseQuiz extends Model
{
    protected $fillable = ['lesson_id','course_id','pass_percent','max_attempts','show_answers_after_submit'];
    protected function casts(): array { return ['pass_percent'=>'integer','max_attempts'=>'integer','show_answers_after_submit'=>'boolean']; }
    public function lesson(){return $this->belongsTo(CourseLesson::class,'lesson_id');}
    public function course(){return $this->belongsTo(Course::class,'course_id');}
    public function questions(){return $this->hasMany(CourseQuizQuestion::class,'quiz_id')->orderBy('sort_order')->orderBy('id');}
    public function attempts(){return $this->hasMany(CourseQuizAttempt::class,'quiz_id');}
}
