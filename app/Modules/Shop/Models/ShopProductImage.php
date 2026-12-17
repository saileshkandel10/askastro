<?php
namespace App\Modules\Shop\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
class ShopProductImage extends Model
{
    protected $fillable=['product_id','disk','path','alt','sort_order'];
    protected function casts(): array { return ['sort_order'=>'integer']; }
    public function product(){return $this->belongsTo(ShopProduct::class,'product_id');}
    public function url(): string { return Storage::disk($this->disk)->url($this->path); }
}
