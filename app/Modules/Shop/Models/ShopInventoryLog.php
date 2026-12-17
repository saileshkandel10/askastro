<?php
namespace App\Modules\Shop\Models;
use Illuminate\Database\Eloquent\Model;
class ShopInventoryLog extends Model
{
    public $timestamps=false;
    public function variant(){return $this->belongsTo(ShopProductVariant::class,'variant_id');}
    protected $fillable=['variant_id','vendor_id','actor_id','type','stock_delta','reserved_delta','stock_after','reserved_after','reason','reference'];
    protected function casts(): array { return ['stock_delta'=>'integer','reserved_delta'=>'integer','stock_after'=>'integer','reserved_after'=>'integer','created_at'=>'datetime']; }
}
