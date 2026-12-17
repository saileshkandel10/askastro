<?php
namespace App\Modules\Marketing\Models;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
class Referral extends Model {
 
 protected $fillable=['referrer_id','referee_id','code','status','flags','signup_ip','device_hash','qualifying_event','qualifying_reference','referrer_reward_paisa','referee_reward_paisa','qualified_at','rewarded_at','void_reason'];
 protected function casts(): array { return ['flags'=>'array','qualified_at'=>'datetime','rewarded_at'=>'datetime','referrer_reward_paisa'=>'integer','referee_reward_paisa'=>'integer']; }
 public function referrer(){return $this->belongsTo(User::class,'referrer_id');} public function referee(){return $this->belongsTo(User::class,'referee_id');}
}
