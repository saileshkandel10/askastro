<?php
namespace App\Modules\Shop\Models;
use Illuminate\Database\Eloquent\Model;
class ShopCartItem extends Model
{
    protected $fillable=['cart_id','variant_id','quantity'];
    protected function casts(): array { return ['quantity'=>'integer']; }
    public function cart(){return $this->belongsTo(ShopCart::class,'cart_id');}
    public function variant(){return $this->belongsTo(ShopProductVariant::class,'variant_id');}
}
