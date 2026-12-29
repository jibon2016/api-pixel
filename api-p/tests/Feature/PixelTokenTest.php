<?php

namespace Tests\Feature;

use App\Models\Pixel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PixelTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_conversions_api_token_is_saved_encrypted_and_never_returned(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $created = $this->postJson('/api/pixels', [
            'name' => 'Shop', 'platform' => 'facebook', 'pixel_id' => '1', 'capi_access_token' => 'secret-token',
        ])->assertCreated()->assertJsonPath('data.has_capi_access_token', true);
        $this->assertStringNotContainsString('secret-token', $created->getContent());

        $pixel = Pixel::sole();
        $this->assertSame('secret-token', $pixel->capi_access_token);
        $this->assertNotSame('secret-token', $pixel->getRawOriginal('capi_access_token'));
        $this->assertArrayNotHasKey('capi_access_token', $pixel->toArray());

        $this->patchJson("/api/pixels/{$pixel->id}", ['capi_access_token' => null])
            ->assertOk()->assertJsonPath('data.has_capi_access_token', false);
    }
}
