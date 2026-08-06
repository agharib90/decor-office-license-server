<?php

namespace Tests\Unit;

use App\Services\Licensing\HardwareIdentityEvidence;
use App\Services\Licensing\HardwareIdentityMatcher;
use InvalidArgumentException;
use Tests\TestCase;

class HardwareIdentityMatcherTest extends TestCase
{
    public function test_full_and_partial_matches_are_same_device(): void
    {
        $full = $this->evidence([
            'product_uuid' => $this->hash('product'),
            'board_serial' => $this->hash('board'),
            'bios_serial' => $this->hash('bios'),
            'system_disk_serial' => $this->hash('disk'),
            'machine_id' => $this->hash('machine'),
        ]);

        $fullResult = app(HardwareIdentityMatcher::class)->compare($full, $full);
        $this->assertSame(100, $fullResult['score']);
        $this->assertSame(1.0, $fullResult['confidence']);
        $this->assertSame(HardwareIdentityMatcher::SAME_DEVICE, $fullResult['decision']);

        $partial = $this->evidence([
            'product_uuid' => $this->hash('product'),
            'board_serial' => $this->hash('board'),
        ]);
        $partialResult = app(HardwareIdentityMatcher::class)->compare($full, $partial);
        $this->assertSame(70, $partialResult['possible_score']);
        $this->assertSame(HardwareIdentityMatcher::SAME_DEVICE, $partialResult['decision']);
        $this->assertCount(3, $partialResult['unavailable']);
    }

    public function test_missing_conflicting_and_different_evidence_are_deterministic(): void
    {
        $expected = $this->evidence([
            'product_uuid' => $this->hash('product-a'),
            'board_serial' => $this->hash('board-a'),
            'bios_serial' => $this->hash('bios-a'),
            'system_disk_serial' => $this->hash('disk-a'),
            'machine_id' => $this->hash('machine-a'),
        ]);
        $missing = app(HardwareIdentityMatcher::class)->compare($expected, $this->evidence([]));
        $this->assertSame(HardwareIdentityMatcher::MANUAL_REVIEW, $missing['decision']);
        $this->assertSame(0, $missing['possible_score']);

        $conflict = $expected;
        $conflict['components']['product_uuid'] = $this->hash('product-b');
        $review = app(HardwareIdentityMatcher::class)->compare($expected, $conflict);
        $this->assertSame(HardwareIdentityMatcher::MANUAL_REVIEW, $review['decision']);
        $this->assertSame(['product_uuid'], $review['strong_conflicts']);

        $different = $this->evidence([
            'product_uuid' => $this->hash('product-b'),
            'board_serial' => $this->hash('board-b'),
            'bios_serial' => $this->hash('bios-b'),
            'system_disk_serial' => $this->hash('disk-b'),
            'machine_id' => $this->hash('machine-b'),
        ]);
        $result = app(HardwareIdentityMatcher::class)->compare($expected, $different);
        $this->assertSame(HardwareIdentityMatcher::DIFFERENT_DEVICE, $result['decision']);
    }

    public function test_raw_hardware_values_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(HardwareIdentityEvidence::class)->normalize([
            'schema_version' => 1,
            'provider' => 'host-php',
            'provider_version' => '1',
            'platform' => 'windows',
            'components' => ['board_serial' => 'RAW-SERIAL-123'],
        ]);
    }

    private function evidence(array $components): array
    {
        return [
            'schema_version' => 1,
            'provider' => 'host-php',
            'provider_version' => '1',
            'platform' => 'windows',
            'components' => array_merge(
                array_fill_keys(HardwareIdentityEvidence::COMPONENTS, null),
                $components,
            ),
        ];
    }

    private function hash(string $value): string
    {
        return hash('sha256', $value);
    }
}
