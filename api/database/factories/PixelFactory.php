<?php

namespace Database\Factories;

use App\Models\Pixel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pixel>
 */
class PixelFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->words(2, true),
            'platform' => fake()->randomElement(['facebook', 'google', 'tiktok', 'custom']),
            'pixel_id' => (string) fake()->numerify('##########'),
            'is_active' => true,
        ];
    }
}
