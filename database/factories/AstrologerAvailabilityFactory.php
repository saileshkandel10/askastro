<?php
namespace Database\Factories;
use App\Modules\Astrologers\Models\AstrologerAvailability;
use App\Modules\Astrologers\Models\AstrologerProfile;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<AstrologerAvailability> */
class AstrologerAvailabilityFactory extends Factory
{
    protected $model = AstrologerAvailability::class;
    public function definition(): array
    {
        return ['astrologer_profile_id'=>AstrologerProfile::factory(),'weekday'=>1,'start_time'=>'09:00:00','end_time'=>'17:00:00','timezone'=>'Asia/Kathmandu','is_break'=>false];
    }
    
}
