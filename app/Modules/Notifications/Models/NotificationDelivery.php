<?php
namespace App\Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Model;
class NotificationDelivery extends Model {
 
 protected $fillable=['user_id','channel','category','template_key','recipient','locale','subject','body','status','attempts','error','metadata','sent_at'];
 protected function casts(): array { return ['metadata'=>'array','sent_at'=>'datetime','attempts'=>'integer']; }
 
}
