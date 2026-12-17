<?php
namespace App\Modules\Courses\Models;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
class CourseReview extends Model
{
    protected $fillable = ['course_id','user_id','enrollment_id','rating','title','body','status'];
    protected function casts(): array { return ['rating'=>'integer']; }
    public function course(){return $this->belongsTo(Course::class,'course_id');}
    public function user(){return $this->belongsTo(User::class);}
}
