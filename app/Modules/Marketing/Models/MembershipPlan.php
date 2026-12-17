<?php
namespace App\Modules\Marketing\Models;
use App\Modules\Cms\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;
class MembershipPlan extends Model {
 use Localized;
 protected $fillable=['slug','tier','name_en','name_ne','name_hi','description_en','description_ne','description_hi','price_paisa','currency','duration_days','benefits','is_active','sort_order'];
 protected function casts(): array { return ['benefits'=>'array','is_active'=>'boolean','price_paisa'=>'integer']; }
 public function memberships(){return $this->hasMany(Membership::class,'plan_id');} public function benefit(string $k,$d=null){return data_get($this->benefits??[],$k,$d);}
}
