<?php
namespace App\Console\Commands;

use App\Services\PeriodBilling;
use Illuminate\Console\Command;

class CloseMonth extends Command
{
    protected $signature = 'sigma:close-month {--month= : Month being closed (YYYY-MM), default = current month}';
    protected $description = 'Month end: generate next month invoices (period billing; students of classes not started yet get none)';

    public function handle(): int
    {
        $closing = $this->option('month') ?: now()->format('Y-m');
        $next = \Carbon\Carbon::createFromFormat('Y-m-d', $closing.'-01')->addMonth()->format('Y-m');
        $created = PeriodBilling::generateMonth($next);
        $this->info("Month $closing closed: $created invoice(s) created for $next.");
        return self::SUCCESS;
    }
}
