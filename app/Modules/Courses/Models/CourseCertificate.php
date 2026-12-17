<?php
namespace App\Modules\Courses\Models;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
class CourseCertificate extends Model
{
    protected $fillable = ['uuid','enrollment_id','user_id','course_id','verification_code','student_name','course_title','instructor_name','issued_at','revoked_at'];
    protected function casts(): array { return ['issued_at'=>'datetime','revoked_at'=>'datetime']; }
    public function enrollment(){return $this->belongsTo(CourseEnrollment::class,'enrollment_id');}
    public function user(){return $this->belongsTo(User::class);}
    public function course(){return $this->belongsTo(Course::class,'course_id');}
}
