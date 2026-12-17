<?php
namespace App\Modules\Support\Models;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Model;
class SupportTicket extends Model {
 
 protected $fillable=['uuid','reference','user_id','guest_name','guest_email','category_id','subject','priority','status','source','assigned_to','sla_due_at','first_response_at','resolved_at','closed_at','satisfaction_rating','satisfaction_comment'];
 protected function casts(): array { return ['sla_due_at'=>'datetime','first_response_at'=>'datetime','resolved_at'=>'datetime','closed_at'=>'datetime']; }
 protected static function booted():void{static::creating(function($m){$m->uuid??=(string)Str::uuid();$m->reference??='SUP-'.now()->format('ymd').'-'.Str::upper(Str::random(6));});} public function user(){return $this->belongsTo(User::class);} public function category(){return $this->belongsTo(SupportCategory::class,'category_id');} public function assignee(){return $this->belongsTo(User::class,'assigned_to');} public function messages(){return $this->hasMany(SupportMessage::class,'ticket_id')->orderBy('id');} public function attachments(){return $this->hasMany(SupportAttachment::class,'ticket_id');}
}
