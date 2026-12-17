<?php
namespace App\Modules\Support\Models;
use App\Modules\Cms\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;
class SupportCategory extends Model {
 use Localized;
 protected $fillable=['slug','name_en','name_ne','name_hi','sla_hours','is_active','sort_order'];
 protected function casts(): array { return ['is_active'=>'boolean']; }
 
}
