<?php
namespace Database\Factories;
use App\Modules\Finance\Models\JournalEntry;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<JournalEntry> */
class JournalEntryFactory extends Factory {
    protected $model = JournalEntry::class;
    public function definition(): array { return []; }
}
