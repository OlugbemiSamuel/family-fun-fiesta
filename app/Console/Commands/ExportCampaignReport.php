<?php

namespace App\Console\Commands;

use App\Models\EmailCampaignLog;
use Illuminate\Console\Command;

class ExportCampaignReport extends Command
{
    protected $signature = 'campaign:export {week=week_1_live}';
    protected $description = 'Export campaign logs to a CSV file in storage/app';

    public function handle()
    {
        $week = $this->argument('week');
        $logs = EmailCampaignLog::where('batch_week', $week)
            ->orderBy('id')
            ->get();

        if ($logs->isEmpty()) {
            $this->warn("No records found for {$week}.");
            return;
        }

        $filename = "{$week}_report_" . now()->format('Y-m-d_His') . '.csv';
        $fullPath = storage_path("app/{$filename}");

        $handle = fopen($fullPath, 'w');
        fputcsv($handle, ['ID', 'Batch Week', 'Name', 'Email', 'Status', 'Last Updated']);

        foreach ($logs as $log) {
            fputcsv($handle, [
                $log->id,
                $log->batch_week,
                $log->name,
                $log->email,
                $log->status === 'opened' ? 'OPENED' : 'SENT / UNOPENED',
                $log->updated_at,
            ]);
        }

        fclose($handle);
        $this->info("Saved report to: storage/app/{$filename}");
    }
}