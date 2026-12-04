<?php

namespace App\Console\Commands;

use App\Services\Billing\SubscriptionLifecycleService;
use Illuminate\Console\Command;

class ProcessSubscriptionLifecycle extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'gms:process-subscriptions';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Synchronize SaaS subscription states, record due transitions, and queue deduplicated billing notices';

    public function __construct(protected SubscriptionLifecycleService $lifecycleService)
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $result = $this->lifecycleService->syncAllAccounts();

        $this->info(sprintf(
            'Processed %d billing account(s): %d transition(s) recorded, %d notice(s) queued.',
            $result->accountsProcessed,
            $result->transitionsRecorded,
            $result->noticesQueued,
        ));

        return self::SUCCESS;
    }
}
