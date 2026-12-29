<?php

namespace Modules\Messenger\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Messenger\Models\ChatContact;
use Modules\Messenger\Models\ChatReferral;

/**
 * @extends Factory<ChatReferral>
 */
class ChatReferralFactory extends Factory
{
    protected $model = ChatReferral::class;

    public function definition(): array
    {
        return [
            'chat_contact_id' => ChatContact::factory(),
            'ad_id' => fake()->numerify('1202##############'),
            'ad_title' => fake()->words(3, true),
            'source' => 'ADS',
            'received_at' => now(),
        ];
    }
}
