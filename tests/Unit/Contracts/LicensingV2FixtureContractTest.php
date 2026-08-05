<?php

namespace Tests\Unit\Contracts;

use App\Services\Licensing\CanonicalJson;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LicensingV2FixtureContractTest extends TestCase
{
    #[DataProvider('fixtureSchemaProvider')]
    public function test_fixture_has_exact_top_level_contract_fields(
        string $fixtureName,
        string $schemaName,
    ): void {
        $fixture = $this->decodeJsonFile(
            "tests/Contracts/Fixtures/licensing-v2/{$fixtureName}",
        );
        $schema = $this->decodeJsonFile(
            "tests/Contracts/Schemas/licensing-v2/{$schemaName}",
        );

        $this->assertSame(
            $schema['required'],
            array_values(array_intersect(
                $schema['required'],
                array_keys($fixture),
            )),
        );
        $this->assertSame(
            [],
            array_values(array_diff(
                array_keys($fixture),
                array_keys($schema['properties']),
            )),
        );
    }

    public function test_heartbeat_fixture_matches_sequence_epoch_and_envelope_decisions(): void
    {
        $request = $this->fixture('heartbeat-request.json');
        $response = $this->fixture('heartbeat-response.json');
        $lease = $response['lease'];

        $this->assertSame(2, $request['schema_version']);
        $this->assertSame(1, $lease['schema_version']);
        $this->assertSame(
            $request['current_lease_sequence'] + 1,
            $lease['payload']['sequence'],
        );
        $this->assertSame(
            $request['current_lease_epoch'],
            $lease['payload']['epoch'],
        );
        $this->assertSame(
            $request['installation_id'],
            $lease['payload']['installation_id'],
        );
        $this->assertSame(
            64,
            strlen(base64_decode($lease['signature'], true)),
        );
    }

    public function test_canonical_json_matches_shared_vector(): void
    {
        $vector = $this->fixture('canonical-json-vector.json');

        $this->assertSame(
            $vector['canonical'],
            app(CanonicalJson::class)->encode($vector['input']),
        );
    }

    public static function fixtureSchemaProvider(): array
    {
        return [
            'heartbeat request' => [
                'heartbeat-request.json',
                'heartbeat-request.schema.json',
            ],
            'heartbeat response' => [
                'heartbeat-response.json',
                'heartbeat-response.schema.json',
            ],
            'error response' => [
                'error-response.json',
                'error-response.schema.json',
            ],
        ];
    }

    private function fixture(string $name): array
    {
        return $this->decodeJsonFile(
            "tests/Contracts/Fixtures/licensing-v2/{$name}",
        );
    }

    /** @throws JsonException */
    private function decodeJsonFile(string $relativePath): array
    {
        $decoded = json_decode(
            file_get_contents(base_path($relativePath)),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $this->assertIsArray($decoded);

        return $decoded;
    }
}
