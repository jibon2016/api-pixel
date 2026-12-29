<?php

namespace Modules\Messenger\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Messenger\Models\FacebookPage;

/**
 * @extends Factory<FacebookPage>
 */
class FacebookPageFactory extends Factory
{
    protected $model = FacebookPage::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'page_id' => fake()->unique()->numerify('##############'),
            'name' => fake()->company(),
            'access_token' => 'page-token',
        ];
    }
}
