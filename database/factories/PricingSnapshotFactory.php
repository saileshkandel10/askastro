<?php
namespace Database\Factories;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Astrologers\Models\PricingSnapshot;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<PricingSnapshot> */
class PricingSnapshotFactory extends Factory
{
    protected $model = PricingSnapshot::class;
    public function definition(): array
    {
        return ['astrologer_profile_id'=>AstrologerProfile::factory(),'service'=>'chat','rate_paisa'=>2000,'currency'=>'NPR','commission_percent'=>20,'resolved_scope'=>'global','provenance'=>[]];
    }
    
}
