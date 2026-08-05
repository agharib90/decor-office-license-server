<?php

namespace Tests\Feature;

use App\Jobs\RunLicenseOperation;
use App\Models\LicenseEvent;
use App\Models\LicenseOperationState;
use App\Services\Licensing\LicenseOperationsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class LicenseAuditOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_events_have_stable_ids_hash_chain_and_are_immutable(): void
    {
        $correlation = (string) Str::uuid();
        $first = LicenseEvent::query()->create([
            'correlation_id' => $correlation,
            'event_type' => 'test.first',
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_SYSTEM,
            'context' => ['before' => ['status' => 'old'], 'after' => ['status' => 'new']],
            'occurred_at' => now(),
        ]);
        $second = LicenseEvent::query()->create([
            'correlation_id' => $correlation,
            'event_type' => 'test.second',
            'outcome' => LicenseEvent::OUTCOME_INFO,
            'source' => LicenseEvent::SOURCE_SYSTEM,
            'occurred_at' => now(),
        ]);

        $this->assertTrue(Str::isUuid($first->event_uuid));
        $this->assertSame($first->event_hash, $second->previous_hash);
        $this->assertSame(['status' => 'old'], $first->before_state);
        $this->assertSame(['status' => 'new'], $first->after_state);
        $this->assertCount(2, LicenseEvent::query()->forCorrelation($correlation)->get());

        $this->expectException(LogicException::class);
        $first->update(['message' => 'tampered']);
    }

    public function test_operations_are_monitored_and_jobs_have_retry_controls(): void
    {
        $result = app(LicenseOperationsService::class)->run('stale-installation-report', true);
        $state = LicenseOperationState::query()->where('operation', 'stale-installation-report')->sole();
        $job = new RunLicenseOperation('stale-installation-report');

        $this->assertSame('healthy', $state->status);
        $this->assertTrue($state->details['dry_run']);
        $this->assertSame('stale-installation-report', $result['operation']);
        $this->assertSame(3, $job->tries);
        $this->assertSame([30, 120, 300], $job->backoff);
        $this->assertSame('license-operation:stale-installation-report', $job->uniqueId());
    }

    public function test_liveness_response_contains_no_sensitive_identifiers(): void
    {
        $response = $this->getJson('/api/health/live')->assertOk()->assertJson([
            'status' => 'ok',
            'service' => 'license-control-plane',
        ]);
        $this->assertStringNotContainsString('key_id', $response->getContent());
        $this->assertStringNotContainsString('license_id', $response->getContent());
    }
}
