<?php
namespace App\Modules\Courses\Models;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
class CourseQuizAttempt extends Model
{
    protected $fillable = ['uuid','enrollment_id','quiz_id','lesson_id','user_id','attempt_number','score_percent','points_earned','points_total','passed','answers','submitted_at'];
    protected function casts(): array { return ['attempt_number'=>'integer','score_percent'=>'integer','points_earned'=>'integer','points_total'=>'integer','passed'=>'boolean','answers'=>'array','submitted_at'=>'datetime']; }
    public function enrollment(){return $this->belongsTo(CourseEnrollment::class,'enrollment_id');}
    public function quiz(){return $this->belongsTo(CourseQuiz::class,'quiz_id');}
    public function lesson(){return $this->belongsTo(CourseLesson::class,'lesson_id');}
    public function user(){return $this->belongsTo(User::class);}
}
