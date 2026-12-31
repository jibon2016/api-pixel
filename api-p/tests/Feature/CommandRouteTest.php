<?php

namespace Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class CommandRouteTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-token-with-at-least-32-characters';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.command_token' => self::TOKEN]);
    }

    public function test_it_needs_the_right_token(): void
    {
        $this->getJson('/api/commands/migrate')->assertForbidden();
        $this->getJson('/api/commands/migrate?token=wrong')->assertForbidden();
        $this->getJson('/api/commands/migrate?token[]='.self::TOKEN)->assertForbidden();
    }

    public function test_an_empty_or_short_token_setting_blocks_everything(): void
    {
        foreach (['', 'short'] as $token) {
            config(['app.command_token' => $token]);
            $this->getJson('/api/commands/migrate?token='.$token)->assertForbidden();
        }
    }

    public function test_it_runs_a_command_and_returns_its_output(): void
    {
        $this->getJson('/api/commands/migrate?token='.self::TOKEN)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('steps.0.command', 'migrate')
            ->assertJsonPath('steps.0.output.0', 'INFO  Nothing to migrate.');

        $this->withToken(self::TOKEN)->getJson('/api/commands/migrate-status')->assertOk();
    }

    public function test_commands_outside_the_list_do_not_run(): void
    {
        $this->getJson('/api/commands/migrate:fresh?token='.self::TOKEN)
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    public function test_it_stops_at_the_first_error_and_reports_it(): void
    {
        $this->mock(Kernel::class, function (MockInterface $mock) {
            $mock->shouldReceive('call')->times(4)->andReturn(0);
            $mock->shouldReceive('call')->once()->withSomeOfArgs('migrate')->andThrow(new RuntimeException('No database'));
        });

        $this->getJson('/api/commands/deploy?token='.self::TOKEN)
            ->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'deploy failed at migrate')
            ->assertJsonPath('steps.4.error', 'No database')
            ->assertJsonCount(5, 'steps');
    }
}
