<?php

namespace Modules\AutomationEditor\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\AutomationEditor\Services\AutomationRunnerService;
use Throwable;

/**
 * Goes on with a run after a Delay box. One try only: a second try could send the same email twice.
 */
class ResumeAutomationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    /**
     * @param  string  $waitKey  the 'key' of the waiting delay step in the run's log
     * @param  array  $payload  trigger data plus the AI texts made before the delay
     * @param  string[]  $path  boxes already passed on the way to this delay
     */
    public function __construct(
        public readonly int $runId,
        public readonly string $waitKey,
        public readonly array $payload,
        public readonly array $path = [],
    ) {}

    public function handle(AutomationRunnerService $runner): void
    {
        $runner->resume($this->runId, $this->waitKey, $this->payload, $this->path);
    }

    public function failed(?Throwable $e): void
    {
        app(AutomationRunnerService::class)->markStopped($this->runId, $this->waitKey, $e?->getMessage() ?: 'The flow stopped after the delay.');
    }
}
