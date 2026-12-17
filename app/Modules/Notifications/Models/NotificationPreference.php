<?php
namespace App\Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Model;
class NotificationPreference extends Model {
 
 protected $fillable=['user_id','channel','category','enabled','consent_at'];
 protected function casts(): array { return ['enabled'=>'boolean','consent_at'=>'datetime']; }
 
}
