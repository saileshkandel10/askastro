<?php
namespace Database\Factories;
use App\Modules\Finance\Models\WithdrawalRequest;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<WithdrawalRequest> */
class WithdrawalRequestFactory extends Factory {
    protected $model = WithdrawalRequest::class;
    public function definition(): array { return []; }
}
