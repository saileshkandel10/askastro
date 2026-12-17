<?php
namespace App\Modules\Courses\Models;
use App\Models\User;
use App\Modules\Finance\Models\AstrologerEarning;
use Illuminate\Database\Eloquent\Model;
class CourseEnrollment extends Model
{
    public const STATUSES = ['active','completed','refunded','revoked'];
    protected $fillable = ['uuid','user_id','course_id','instructor_id','status','price_paisa','gross_price_paisa','discount_paisa','coupon_code','discount_source','commission_percent_bps','commission_scope','commission_paisa','instructor_net_paisa','currency','earning_id','journal_entry_id','progress_percent','last_lesson_id','enrolled_at','completed_at','refunded_at','refund_reason','idempotency_key','metadata'];
    protected function casts(): array { return ['price_paisa'=>'integer','gross_price_paisa'=>'integer','discount_paisa'=>'integer','commission_percent_bps'=>'integer','commission_paisa'=>'integer','instructor_net_paisa'=>'integer','progress_percent'=>'integer','metadata'=>'array','enrolled_at'=>'datetime','completed_at'=>'datetime','refunded_at'=>'datetime']; }
    public function user(){return $this->belongsTo(User::class);}
    public function course(){return $this->belongsTo(Course::class,'course_id');}
    public function instructor(){return $this->belongsTo(CourseInstructor::class,'instructor_id');}
    public function earning(){return $this->belongsTo(AstrologerEarning::class,'earning_id');}
    public function progress(){return $this->hasMany(CourseLessonProgress::class,'enrollment_id');}
    public function attempts(){return $this->hasMany(CourseQuizAttempt::class,'enrollment_id');}
    public function submissions(){return $this->hasMany(CourseAssignmentSubmission::class,'enrollment_id');}
    public function certificate(){return $this->hasOne(CourseCertificate::class,'enrollment_id');}
    public function refunds(){return $this->hasMany(CourseRefund::class,'enrollment_id');}
    public function isActive(): bool { return in_array($this->status, ['active','completed'], true); }
}
