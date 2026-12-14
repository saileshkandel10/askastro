<?php
namespace Database\Factories;
use App\Modules\Finance\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<Invoice> */
class InvoiceFactory extends Factory {
    protected $model = Invoice::class;
    public function definition(): array { return []; }
}
