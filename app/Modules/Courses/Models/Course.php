<?php
namespace App\Modules\Courses\Models;
use App\Modules\Courses\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
class Course extends Model
{
    use Localized;
    public const STATUSES = ['draft','submitted','under_review','changes_requested','approved','rejected','published','unpublished'];
    public const DIFFICULTIES = ['beginner','intermediate','advanced','all_levels'];
    protected $fillable = ['instructor_id','category_id','slug','title_en','title_ne','title_hi','subtitle_en','subtitle_ne','subtitle_hi','description_en','description_ne','description_hi','outcomes_en','outcomes_ne','outcomes_hi','requirements_en','requirements_ne','requirements_hi','thumbnail_disk','thumbnail_path','trailer_type','trailer_disk','trailer_path','trailer_url','difficulty','language','price_paisa','compare_price_paisa','currency','status','moderation_reason','reviewed_by','reviewed_at','submitted_at','published_at','certificate_enabled','certificate_min_progress_percent','certificate_requires_quiz_pass','sort_order'];
    protected function casts(): array { return ['price_paisa'=>'integer','compare_price_paisa'=>'integer','certificate_enabled'=>'boolean','certificate_min_progress_percent'=>'integer','certificate_requires_quiz_pass'=>'boolean','sort_order'=>'integer','reviewed_at'=>'datetime','submitted_at'=>'datetime','published_at'=>'datetime']; }
    public function instructor(){return $this->belongsTo(CourseInstructor::class,'instructor_id');}
    public function category(){return $this->belongsTo(CourseCategory::class,'category_id');}
    public function sections(){return $this->hasMany(CourseSection::class,'course_id')->orderBy('sort_order')->orderBy('id');}
    public function lessons(){return $this->hasMany(CourseLesson::class,'course_id')->orderBy('sort_order')->orderBy('id');}
    public function enrollments(){return $this->hasMany(CourseEnrollment::class,'course_id');}
    public function reviews(){return $this->hasMany(CourseReview::class,'course_id');}
    public function events(){return $this->hasMany(CourseReviewEvent::class,'course_id')->orderBy('id');}
    public function isFree(): bool { return $this->price_paisa === 0; }
    public function thumbnailUrl(): ?string
    {
        return $this->thumbnail_path ? Storage::disk($this->thumbnail_disk ?: 'public')->url($this->thumbnail_path) : null;
    }
    /** Publicly visible only when published by an approved instructor. */
    public function scopePublished($q){ return $q->where('status','published')->whereHas('instructor',fn($v)=>$v->where('status','approved')); }
}
