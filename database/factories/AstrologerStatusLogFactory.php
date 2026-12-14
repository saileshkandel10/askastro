<?php
namespace Database\Factories;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Astrologers\Models\AstrologerStatusLog;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<AstrologerStatusLog> */
class AstrologerStatusLogFactory extends Factory
{
    protected $model = AstrologerStatusLog::class;
    public function definition(): array
    {
        return ['astrologer_profile_id'=>AstrologerProfile::factory(),'from_status'=>'draft','to_status'=>'pending'];
    }
    
}
