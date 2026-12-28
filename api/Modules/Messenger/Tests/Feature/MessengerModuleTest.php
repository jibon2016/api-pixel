<?php

namespace Modules\Messenger\Tests\Feature;

use Dotenv\Dotenv;
use Modules\Messenger\Providers\MessengerServiceProvider;
use Tests\TestCase;

class MessengerModuleTest extends TestCase
{
    public function test_the_module_is_loaded(): void
    {
        $this->assertTrue($this->app->providerIsLoaded(MessengerServiceProvider::class));
        $this->assertSame('Messenger', config('messenger.name'));
    }

    public function test_every_variable_in_the_example_file_is_used_by_the_config(): void
    {
        $variables = Dotenv::parse(file_get_contents(__DIR__.'/../../.env.example'));
        $config = file_get_contents(__DIR__.'/../../Config/config.php');

        $this->assertNotEmpty($variables);
        foreach (array_keys($variables) as $variable) {
            $this->assertStringStartsWith('MESSENGER_', $variable);
            $this->assertStringContainsString("env('{$variable}'", $config);
        }
    }
}
