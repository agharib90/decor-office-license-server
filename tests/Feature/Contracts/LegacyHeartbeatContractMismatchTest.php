<?php

namespace Tests\Feature\Contracts;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegacyHeartbeatContractMismatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_endpoint_rejects_the_client_v2_heartbeat_contract(): void
    {
        $request = json_decode(
            file_get_contents(
                base_path('tests/Contracts/Fixtures/licensing-v2/heartbeat-request.json'),
            ),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $this->postJson(route('api.v1.heartbeat'), $request)
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonMissingPath('lease')
            ->assertJsonMissingPath('data.lease');
    }
}
