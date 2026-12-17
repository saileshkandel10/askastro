<?php
namespace App\Modules\Courses\Models;
use Illuminate\Database\Eloquent\Model;
class CourseRefund extends Model
{
    protected $fillable = ['uuid','enrollment_id','amount_paisa','reason','breakdown','idempotency_key','created_by'];
    protected function casts(): array { return ['amount_paisa'=>'integer','breakdown'=>'array']; }
    public function enrollment(){return $this->belongsTo(CourseEnrollment::class,'enrollment_id');}
}
