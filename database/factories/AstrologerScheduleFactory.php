<?php
namespace Database\Factories;
use App\Modules\Astrologers\Models\AstrologerSchedule;
use App\Modules\Astrologers\Models\AstrologerProfile;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<AstrologerSchedule> */
class AstrologerScheduleFactory extends Factory
{
    protected $model = AstrologerSchedule::class;
    public function definition(): array
    {
        return ['astrologer_profile_id'=>AstrologerProfile::factory(),'slot_duration_minutes'=>30,'buffer_minutes'=>0,'minimum_notice_minutes'=>60,'max_advance_days'=>30];
    }
    
}
