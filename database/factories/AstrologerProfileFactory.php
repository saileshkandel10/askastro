<?php
namespace Database\Factories;
use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<AstrologerProfile> */
class AstrologerProfileFactory extends Factory
{
    protected $model = AstrologerProfile::class;
    public function definition(): array
    {
        return ['user_id'=>User::factory(),'slug'=>Str::slug(fake()->unique()->name()).'-'.fake()->unique()->numberBetween(1000,999999),
            'display_name'=>fake()->name(),'headline'=>fake()->sentence(4),'bio'=>fake()->paragraph(),
            'experience_years'=>fake()->numberBetween(1,30),'qualifications'=>fake()->sentence(),
            'timezone'=>'Asia/Kathmandu','status'=>'draft','is_active'=>false,'is_visible'=>true,
            'online_status'=>'offline','profile_completion'=>50];
    }
    public function approved(): static { return $this->state(fn()=>['status'=>'approved','is_active'=>true,'approved_at'=>now(),'profile_completion'=>100,'agreement_accepted_at'=>now(),'agreement_version'=>'1.0']); }
    public function pending(): static { return $this->state(fn()=>['status'=>'pending','submitted_at'=>now(),'profile_completion'=>100]); }
    public function online(): static { return $this->state(fn()=>['online_status'=>'online','last_seen_at'=>now()]); }
}
