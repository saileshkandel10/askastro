<?php
namespace Database\Factories;
use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Astrologers\Models\SlotReservation;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<SlotReservation> */
class SlotReservationFactory extends Factory
{
    protected $model = SlotReservation::class;
    public function definition(): array
    {
        return ['astrologer_profile_id'=>AstrologerProfile::factory(),'customer_id'=>User::factory(),'service'=>'chat','starts_at'=>now()->addDay(),'ends_at'=>now()->addDay()->addMinutes(30),'status'=>'confirmed'];
    }
    
}
