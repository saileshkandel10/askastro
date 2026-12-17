<?php
namespace App\Modules\Courses\Models;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
class CourseReviewEvent extends Model
{
    public $timestamps = false;
    protected $fillable = ['course_id','actor_id','from_status','to_status','note','created_at'];
    protected function casts(): array { return ['created_at'=>'datetime']; }
    public function course(){return $this->belongsTo(Course::class,'course_id');}
    public function actor(){return $this->belongsTo(User::class,'actor_id');}
}
