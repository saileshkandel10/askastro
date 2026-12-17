<?php
namespace App\Modules\Shop\Models;
use Illuminate\Database\Eloquent\Model;
class ShopOrderEvent extends Model
{
    public $timestamps=false;
    protected $fillable=['order_id','sub_order_id','actor_id','from_status','to_status','note','metadata'];
    protected function casts(): array { return ['metadata'=>'array','created_at'=>'datetime']; }
}
