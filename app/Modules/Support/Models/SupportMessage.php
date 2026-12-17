<?php
namespace App\Modules\Support\Models;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
class SupportMessage extends Model {
 
 protected $fillable=['ticket_id','user_id','body','is_internal','is_staff'];
 protected function casts(): array { return ['is_internal'=>'boolean','is_staff'=>'boolean']; }
 public function ticket(){return $this->belongsTo(SupportTicket::class,'ticket_id');} public function user(){return $this->belongsTo(User::class);} public function attachments(){return $this->hasMany(SupportAttachment::class,'message_id');}
}
