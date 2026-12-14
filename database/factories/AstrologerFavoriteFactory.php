<?php
namespace Database\Factories;
use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerFavorite;
use App\Modules\Astrologers\Models\AstrologerProfile;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<AstrologerFavorite> */
class AstrologerFavoriteFactory extends Factory
{
    protected $model = AstrologerFavorite::class;
    public function definition(): array
    {
        return ['user_id'=>User::factory(),'astrologer_profile_id'=>AstrologerProfile::factory()];
    }
    
}
