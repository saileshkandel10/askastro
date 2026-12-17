<?php
namespace App\Modules\Courses\Models;
use App\Modules\Courses\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;
class CourseQuizQuestion extends Model
{
    use Localized;
    public const TYPES = ['single','multiple','true_false'];
    protected $fillable = ['quiz_id','question_en','question_ne','question_hi','type','points','explanation_en','explanation_ne','explanation_hi','sort_order'];
    protected function casts(): array { return ['points'=>'integer','sort_order'=>'integer']; }
    public function quiz(){return $this->belongsTo(CourseQuiz::class,'quiz_id');}
    public function options(){return $this->hasMany(CourseQuizOption::class,'question_id')->orderBy('sort_order')->orderBy('id');}
    public function localizedQuestion(?string $locale = null): string { return (string) $this->localized('question', $locale); }
    public function localizedExplanation(?string $locale = null): ?string { return $this->localized('explanation', $locale); }
}
