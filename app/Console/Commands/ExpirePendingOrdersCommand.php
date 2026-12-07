<?php

namespace App\Console\Commands;

use App\Orders\ExpirePendingOrders;
use Illuminate\Console\Command;

class ExpirePendingOrdersCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'orders:expire-pending {--minutes= : Override the unpaid lifetime (default: payments.pending_order_ttl_minutes)}';

    /**
     * @var string
     */
    protected $description = 'Cancel unpaid orders past the deadline and return their stock';

    public function handle(ExpirePendingOrders $expire): int
    {
        $minutes = (int) ($this->option('minutes') ?? config('payments.pending_order_ttl_minutes'));

        if ($minutes < 1) {
            $this->components->error('The lifetime must be at least 1 minute.');

            return self::FAILURE;
        }

        $expired = $expire->handle(now()->subMinutes($minutes));

        $this->components->info(count($expired).' unpaid order(s) expired.');

        foreach ($expired as $number) {
            $this->line("  {$number}");
        }

        return self::SUCCESS;
    }
}
