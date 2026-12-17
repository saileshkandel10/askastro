<?php
namespace App\Modules\Courses\Models;
use App\Modules\Courses\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;
class CourseQuizOption extends Model
{
    use Localized;
    protected $fillable = ['question_id','text_en','text_ne','text_hi','is_correct','sort_order'];
    protected $hidden = ['is_correct'];
    protected function casts(): array { return ['is_correct'=>'boolean','sort_order'=>'integer']; }
    public function question(){return $this->belongsTo(CourseQuizQuestion::class,'question_id');}
    public function localizedText(?string $locale = null): string { return (string) $this->localized('text', $locale); }
}
