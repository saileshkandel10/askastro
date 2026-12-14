<?php
namespace Database\Factories;
use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Astrologers\Models\AstrologerReview;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<AstrologerReview> */
class AstrologerReviewFactory extends Factory
{
    protected $model = AstrologerReview::class;
    public function definition(): array
    {
        return ['astrologer_profile_id'=>AstrologerProfile::factory(),'customer_id'=>User::factory(),'rating'=>5,'title'=>fake()->sentence(3),'body'=>fake()->sentence(),'status'=>'published'];
    }
    
}
