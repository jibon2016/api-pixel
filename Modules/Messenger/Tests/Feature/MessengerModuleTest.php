<?php

namespace Modules\Messenger\Tests\Feature;

use Modules\Messenger\Providers\MessengerServiceProvider;
use Tests\TestCase;

class MessengerModuleTest extends TestCase
{
    public function test_the_module_is_loaded(): void
    {
        $this->assertTrue($this->app->providerIsLoaded(MessengerServiceProvider::class));
        $this->assertSame('Messenger', config('messenger.name'));
    }
}
