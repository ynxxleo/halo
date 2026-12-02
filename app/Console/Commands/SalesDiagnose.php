<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SalesDiagnose extends Command
{
    protected $signature = 'sales:diagnose';

    protected $description = 'Check DirectAdmin compatibility without exposing secrets or calling providers';

    public function handle(): int
    {
        $checks = ['PHP >= 8.2' => version_compare(PHP_VERSION, '8.2', '>='), 'cURL' => extension_loaded('curl'), 'OpenSSL' => extension_loaded('openssl'),
            'Fileinfo' => extension_loaded('fileinfo'), 'mbstring' => extension_loaded('mbstring'),
            'Durable queue' => in_array(config('sales_assistant.queue_connection'), ['database', 'redis'], true),
            'Retry window > timeout' => config('queue.connections.'.config('sales_assistant.queue_connection').'.retry_after') > config('sales_assistant.job_timeout'),
            'Durable cache' => config('cache.default') !== 'array',
            'Private storage writable' => is_writable(storage_path('app')), 'Encryption key configured' => filled(config('app.key'))];
        $checks['Private media disk'] = config('sales_assistant.media_disk') !== 'public' && config('filesystems.disks.'.config('sales_assistant.media_disk').'.visibility') !== 'public';
        try {
            $checks['Migrations installed'] = Schema::hasTable('sales_messages') && Schema::hasTable('jobs');
            $checks['Database reachable'] = DB::select('select 1') !== [];
        } catch (\Throwable) {
            $checks['Database reachable'] = false;
        }
        try {
            $lock = Cache::lock('sales:diagnostic', 5);
            $checks['Atomic cache lock'] = $lock->get();
            if ($checks['Atomic cache lock']) {
                $lock->release();
            }
        } catch (\Throwable) {
            $checks['Atomic cache lock'] = false;
        }
        foreach ($checks as $label => $ok) {
            $this->line(($ok ? 'PASS ' : 'FAIL ').$label);
        }
        $this->line('CLI binary: '.PHP_BINARY);
        $this->line('Memory limit: '.ini_get('memory_limit').'; max_execution_time: '.ini_get('max_execution_time'));
        $this->line('pcntl hard job timeout: '.(function_exists('pcntl_alarm') ? 'available' : 'unavailable; rely on bounded HTTP calls and verify hosting execution limits'));
        $this->line('Scheduler subprocess support: '.(function_exists('proc_open') ? 'available' : 'unavailable; configure direct sales:work and sales:maintain cron instead'));
        $this->line('Confirm cron frequency, HTTPS egress, disk quota and MySQL connection limits in DirectAdmin. This command does not verify them.');

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
