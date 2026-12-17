<?php
namespace App\Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Model;
class PushSubscription extends Model {
 
 protected $fillable=['user_id','endpoint_hash','endpoint','keys','user_agent'];
 protected function casts(): array { return ['keys'=>'array']; }
 
}
