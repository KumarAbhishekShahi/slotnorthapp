<?php

declare(strict_types=1);

namespace SlotNorth\Jobs;

use SlotNorth\Core\App;
use SlotNorth\Core\Ids;

/** Nightly check of the audit chain. Every platform admin gets one alert a day while it is broken. */
final class AuditVerify implements Job
{
    public function __construct(private readonly App $app)
    {
    }

    public function name(): string
    {
        return 'audit:verify';
    }

    public function run(): JobResult
    {
        $check = $this->app->audit()->verify();
        if ($check['ok']) {
            return new JobResult(true, $check['rows'], 'Audit log is intact.');
        }
        $reference = Ids::reference();
        $this->app->logger()->event('critical', 'audit.broken', $reference, ['row' => $check['broken_id'], 'reason' => $check['reason']]);
        $date = $this->app->clock()->now()->format('Y-m-d');
        foreach ($this->app->users()->activePlatformAdmins() as $admin) {
            $this->app->notifier()->toUser(
                $admin['id'],
                'audit_alert',
                $admin['locale'],
                "audit_alert:{$admin['id']}:{$date}",
                ['ref' => $reference, 'link' => '/ops/system'],
            );
        }

        return new JobResult(false, $check['rows'], "Audit log is broken at row {$check['broken_id']} ({$check['reason']}). Reference: {$reference}");
    }
}
