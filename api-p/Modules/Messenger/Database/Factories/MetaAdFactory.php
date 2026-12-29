<?php

namespace Modules\Messenger\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Messenger\Models\MetaAd;

/**
 * @extends Factory<MetaAd>
 */
class MetaAdFactory extends Factory
{
    protected $model = MetaAd::class;

    public function definition(): array
    {
        return [
            'ad_id' => fake()->unique()->numerify('1202##############'),
            'name' => fake()->words(3, true),
            'adset_name' => fake()->words(2, true),
            'campaign_name' => fake()->words(2, true),
            'fetched_at' => now(),
        ];
    }
}
