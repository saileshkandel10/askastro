<?php
namespace App\Modules\Courses\Models;
use App\Modules\Courses\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;
class CourseLesson extends Model
{
    use Localized;
    public const TYPES = ['video_upload','video_external','pdf','text','assignment','quiz'];
    protected $fillable = ['course_id','section_id','title_en','title_ne','title_hi','type','is_preview','sort_order','duration_seconds','content_en','content_ne','content_hi','file_disk','file_path','file_original_name','file_mime','file_size_bytes','external_url','external_provider','external_id','assignment_max_score'];
    protected $hidden = ['file_path','file_disk'];
    protected function casts(): array { return ['is_preview'=>'boolean','sort_order'=>'integer','duration_seconds'=>'integer','file_size_bytes'=>'integer','assignment_max_score'=>'integer']; }
    public function course(){return $this->belongsTo(Course::class,'course_id');}
    public function section(){return $this->belongsTo(CourseSection::class,'section_id');}
    public function quiz(){return $this->hasOne(CourseQuiz::class,'lesson_id');}
    public function localizedContent(?string $locale = null): ?string { return $this->localized('content', $locale); }
    public function embedUrl(): ?string
    {
        if ($this->type !== 'video_external' || ! $this->external_id) return null;
        return $this->external_provider === 'vimeo'
            ? 'https://player.vimeo.com/video/'.$this->external_id
            : 'https://www.youtube-nocookie.com/embed/'.$this->external_id;
    }
}
