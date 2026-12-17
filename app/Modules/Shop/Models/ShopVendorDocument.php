<?php
namespace App\Modules\Shop\Models;
use Illuminate\Database\Eloquent\Model;
class ShopVendorDocument extends Model
{
    protected $fillable=['vendor_id','type','disk','path','original_name','mime','size_bytes','status'];
    protected function casts(): array { return ['size_bytes'=>'integer']; }
    public function vendor(){return $this->belongsTo(ShopVendor::class,'vendor_id');}
}
