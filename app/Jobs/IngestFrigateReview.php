<?php

namespace App\Jobs;

use App\Services\Frigate\IngestionOutcome;
use App\Services\Frigate\ReviewIngestor;
use App\Services\Frigate\ReviewMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class IngestFrigateReview implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [1, 5];

    public function __construct(public readonly ReviewMessage $message) {}

    public function handle(ReviewIngestor $ingestor): void
    {
        $outcome = $ingestor->ingest($this->message);

        if ($outcome !== IngestionOutcome::Created && $outcome !== IngestionOutcome::Updated) {
            Log::info('Frigate : revue non retenue.', ['outcome' => $outcome->value]);
        }
    }
}
