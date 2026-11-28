<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Doctor\CheckResult;
use Crom\Doctor\Doctor;
use Illuminate\Console\Command;

class DoctorCommand extends Command
{
    protected $signature = 'crom:doctor {--json : Output JSON}';

    protected $description = 'Run Crom health checks';

    public function handle(Doctor $doctor): int
    {
        $report = $doctor->report();

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $report['ok'] ? self::SUCCESS : self::FAILURE;
        }

        foreach ($report['checks'] as $check) {
            $icon = match ($check['status']) {
                CheckResult::PASS => '<info>PASS</info>',
                CheckResult::WARN => '<comment>WARN</comment>',
                default => '<error>FAIL</error>',
            };
            $this->line(sprintf('[%s] %s — %s', strip_tags($icon) === 'PASS' ? 'PASS' : ($check['status'] === 'warn' ? 'WARN' : 'FAIL'), $check['label'], $check['message']));
            if (! empty($check['fix'])) {
                $this->line('       Fix: '.$check['fix']);
            }
        }

        $this->newLine();
        $this->line(sprintf('Failed: %d  Warned: %d', $report['failed'], $report['warned']));

        return $report['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
