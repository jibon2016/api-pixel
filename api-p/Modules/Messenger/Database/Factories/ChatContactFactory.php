<?php

namespace Modules\Messenger\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Messenger\Models\ChatContact;
use Modules\Messenger\Models\FacebookPage;

/**
 * @extends Factory<ChatContact>
 */
class ChatContactFactory extends Factory
{
    protected $model = ChatContact::class;

    public function definition(): array
    {
        return [
            'channel' => 'messenger',
            'account_type' => 'facebook_page',
            'account_id' => FacebookPage::factory(),
            'external_id' => fake()->unique()->numerify('################'),
        ];
    }
}
