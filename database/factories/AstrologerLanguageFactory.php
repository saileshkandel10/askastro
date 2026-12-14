<?php
namespace Database\Factories;
use App\Modules\Astrologers\Models\AstrologerLanguage;
use App\Modules\Astrologers\Models\AstrologerProfile;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<AstrologerLanguage> */
class AstrologerLanguageFactory extends Factory
{
    protected $model = AstrologerLanguage::class;
    public function definition(): array
    {
        return ['astrologer_profile_id'=>AstrologerProfile::factory(),'language_code'=>fake()->randomElement(['en','ne','hi']),'language_name'=>'English','proficiency'=>'fluent'];
    }
    
}
