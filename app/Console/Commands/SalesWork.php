<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SalesWork extends Command
{
    protected $signature = 'sales:work {--max-time=45 : Stop accepting new jobs after this many seconds}';

    protected $description = 'Run a bounded WhatsApp AI database worker with an overlap lock';

    public function handle(): int
    {
        if (! Schema::hasTable('sales_messages')) {
            return self::SUCCESS;
        }
        $connection = config('sales_assistant.queue_connection');
        if ($connection === 'sync' || ! config('queue.connections.'.$connection)) {
            $this->error('Choose a durable configured queue connection.');

            return self::FAILURE;
        }
        if (config('cache.default') === 'array' && ! app()->environment('testing')) {
            $this->error('A durable cache lock store is required. Use CACHE_STORE=database.');

            return self::FAILURE;
        }
        $lock = Cache::lock('sales:cron-worker', 240);
        if (! $lock->get()) {
            $this->info('Another short worker is active.');

            return self::SUCCESS;
        }
        try {
            $this->call('sales:recover');

            return $this->call('queue:work', ['connection' => $connection, '--queue' => config('sales_assistant.queue'), '--stop-when-empty' => true,
                '--max-time' => min(60, max(1, (int) $this->option('max-time'))), '--max-jobs' => 20, '--timeout' => config('sales_assistant.job_timeout'), '--tries' => config('sales_assistant.max_attempts'), '--sleep' => 1, '--memory' => 128]);
        } finally {
            $lock->release();
        }
    }
}
