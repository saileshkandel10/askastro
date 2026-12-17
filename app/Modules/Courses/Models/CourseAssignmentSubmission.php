<?php
namespace App\Modules\Courses\Models;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
class CourseAssignmentSubmission extends Model
{
    protected $fillable = ['uuid','enrollment_id','lesson_id','user_id','content','file_disk','file_path','file_original_name','status','score','max_score','feedback','graded_by','graded_at'];
    protected $hidden = ['file_path','file_disk'];
    protected function casts(): array { return ['score'=>'integer','max_score'=>'integer','graded_at'=>'datetime']; }
    public function enrollment(){return $this->belongsTo(CourseEnrollment::class,'enrollment_id');}
    public function lesson(){return $this->belongsTo(CourseLesson::class,'lesson_id');}
    public function user(){return $this->belongsTo(User::class);}
}
