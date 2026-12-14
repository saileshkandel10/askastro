<?php
namespace Database\Factories;
use App\Modules\Astrologers\Models\AstrologerException;
use App\Modules\Astrologers\Models\AstrologerProfile;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<AstrologerException> */
class AstrologerExceptionFactory extends Factory
{
    protected $model = AstrologerException::class;
    public function definition(): array
    {
        return ['astrologer_profile_id'=>AstrologerProfile::factory(),'date'=>now()->addDays(3)->toDateString(),'type'=>'holiday','timezone'=>'Asia/Kathmandu'];
    }
    
}
