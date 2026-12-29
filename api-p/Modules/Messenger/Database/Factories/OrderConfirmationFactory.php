<?php

namespace Modules\Messenger\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Messenger\Enums\PixelStatus;
use Modules\Messenger\Models\ChatContact;
use Modules\Messenger\Models\OrderConfirmation;

/**
 * @extends Factory<OrderConfirmation>
 */
class OrderConfirmationFactory extends Factory
{
    protected $model = OrderConfirmation::class;

    public function definition(): array
    {
        return [
            'chat_contact_id' => ChatContact::factory(),
            'channel' => 'messenger',
            'message_id' => fake()->unique()->bothify('m_????########'),
            'message_text' => config('messenger.order_confirm_phrase'),
            'confirmed_at' => now(),
            'pixel_status' => PixelStatus::Pending,
        ];
    }
}
