<?php

namespace Modules\Messenger\Tests\Feature;

use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Messenger\Enums\PixelStatus;
use Modules\Messenger\Models\ChatReferral;
use Modules\Messenger\Models\FacebookPage;
use Modules\Messenger\Models\MetaAd;
use Modules\Messenger\Models\OrderConfirmation;
use Modules\Messenger\Tests\MessengerTestCase;

class ModelsTest extends MessengerTestCase
{
    public function test_an_order_leads_back_to_its_ad_customer_and_page(): void
    {
        $referral = ChatReferral::factory()->create();
        $order = OrderConfirmation::factory()->for($referral->contact, 'contact')->for($referral, 'referral')->create()->fresh();

        $this->assertSame(PixelStatus::Pending, $order->pixel_status);
        $this->assertTrue($order->referral->is($referral));
        $this->assertInstanceOf(FacebookPage::class, $order->contact->account);
        $this->assertTrue($order->contact->account->contacts->first()->orders->first()->is($order));
        $this->assertModelExists(MetaAd::factory()->create());
    }

    public function test_the_page_token_is_encrypted_and_hidden(): void
    {
        $page = FacebookPage::factory()->create(['access_token' => 'secret-token']);

        $this->assertNotSame('secret-token', $page->getRawOriginal('access_token'));
        $this->assertSame('secret-token', $page->fresh()->access_token);
        $this->assertArrayNotHasKey('access_token', $page->toArray());
    }

    public function test_the_same_message_cannot_be_saved_twice(): void
    {
        OrderConfirmation::factory()->create(['message_id' => 'm_1']);

        $this->expectException(UniqueConstraintViolationException::class);
        OrderConfirmation::factory()->create(['message_id' => 'm_1']);
    }
}
