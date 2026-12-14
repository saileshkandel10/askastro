<?php

namespace Database\Factories;

use App\Modules\Notifications\Models\NotificationTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<NotificationTemplate> */
class NotificationTemplateFactory extends Factory
{
    protected $model = NotificationTemplate::class;

    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(2, '_'),
            'locale' => 'en',
            'channel' => 'mail',
            'subject' => fake()->sentence(),
            'body' => 'Hello {{name}}, '.fake()->sentence(),
            'placeholders' => ['name'],
        ];
    }
}
