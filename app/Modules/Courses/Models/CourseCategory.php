<?php
namespace App\Modules\Courses\Models;
use App\Modules\Courses\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;
class CourseCategory extends Model
{
    use Localized;
    protected $fillable = ['slug','name_en','name_ne','name_hi','description_en','description_ne','description_hi','icon','commission_percent_bps','sort_order','is_active'];
    protected function casts(): array { return ['commission_percent_bps'=>'integer','sort_order'=>'integer','is_active'=>'boolean']; }
    public function courses(){return $this->hasMany(Course::class,'category_id');}
}
