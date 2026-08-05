<?php

namespace App\Jobs;

use App\Services\Licensing\LicenseOperationsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunLicenseOperation implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    /** @var list<int> */
    public array $backoff = [30, 120, 300];

    public int $uniqueFor = 600;

    public function __construct(public readonly string $operation) {}

    public function uniqueId(): string
    {
        return 'license-operation:'.$this->operation;
    }

    public function handle(LicenseOperationsService $operations): void
    {
        $operations->run($this->operation);
    }
}
