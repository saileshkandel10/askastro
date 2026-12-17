<?php
namespace App\Modules\Courses\Models;
use App\Modules\Courses\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;
class CourseSection extends Model
{
    use Localized;
    protected $fillable = ['course_id','title_en','title_ne','title_hi','sort_order'];
    protected function casts(): array { return ['sort_order'=>'integer']; }
    public function course(){return $this->belongsTo(Course::class,'course_id');}
    public function lessons(){return $this->hasMany(CourseLesson::class,'section_id')->orderBy('sort_order')->orderBy('id');}
}
