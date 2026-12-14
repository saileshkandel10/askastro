<?php
namespace Database\Factories;
use App\Modules\Astrologers\Models\AstrologerPricing;
use App\Modules\Astrologers\Models\AstrologerProfile;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<AstrologerPricing> */
class AstrologerPricingFactory extends Factory
{
    protected $model = AstrologerPricing::class;
    public function definition(): array
    {
        return ['astrologer_profile_id'=>AstrologerProfile::factory(),'service'=>'chat','rate_paisa'=>2500,'currency'=>'NPR','is_active'=>true];
    }
    
}
