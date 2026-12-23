<?php

declare(strict_types=1);

namespace SlotNorth\Jobs;

use SlotNorth\Core\App;
use SlotNorth\Core\Ids;
use Throwable;

/** Runs a job once at a time and records the run in cron_runs. */
final class JobRunner
{
    public function __construct(private readonly App $app)
    {
    }

    /** Null when the same job is already running. */
    public function run(Job $job): ?JobResult
    {
        $db = $this->app->db();
        // MariaDB locks are shared by the whole server, so the name includes this database.
        $lock = substr(hash('sha256', $db->databaseName() . '|' . $job->name()), 0, 60);
        if (!$db->lock($lock, 0)) {
            return null;
        }
        try {
            $run = $this->app->cronRuns()->start($job->name(), $this->app->clock()->sql());
            try {
                $result = $job->run();
            } catch (Throwable $error) {
                $reference = Ids::reference();
                $this->app->logger()->error($error, $reference, 'job ' . $job->name());
                $result = new JobResult(false, 0, 'Failed. Reference: ' . $reference);
            }
            $this->app->cronRuns()->finish($run, $result->ok, $result->items, $result->message, $this->app->clock()->sql());

            return $result;
        } finally {
            $db->unlock($lock);
        }
    }
}
