<?php
namespace App\Modules\Support\Models;

use Illuminate\Database\Eloquent\Model;
class SupportAttachment extends Model {
 
 protected $fillable=['ticket_id','message_id','disk','path','original_name','mime','size'];
 protected function casts(): array { return ['size'=>'integer']; }
 public function ticket(){return $this->belongsTo(SupportTicket::class,'ticket_id');}
}
