<?php
namespace Database\Factories;
use App\Modules\Astrologers\Models\PricingRule;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<PricingRule> */
class PricingRuleFactory extends Factory
{
    protected $model = PricingRule::class;
    public function definition(): array
    {
        return ['scope'=>'global','service'=>null,'rate_paisa'=>2000,'currency'=>'NPR','priority'=>0,'is_active'=>true];
    }
    
}
