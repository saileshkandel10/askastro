<?php
namespace Database\Factories;
use App\Modules\Astrologers\Models\Specialization;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<Specialization> */
class SpecializationFactory extends Factory
{
    protected $model = Specialization::class;
    public function definition(): array
    {
        return ['slug'=>Str::slug(fake()->unique()->words(2,true)),'name_en'=>fake()->words(2,true),'name_ne'=>fake()->words(2,true),'name_hi'=>fake()->words(2,true),'icon'=>'sparkles','sort_order'=>0,'is_active'=>true];
    }
    
}
