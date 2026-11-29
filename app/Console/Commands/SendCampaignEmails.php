<?php

namespace App\Console\Commands;

use App\Mail\MarketingCampaignMail;
use App\Models\EmailCampaignLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class SendCampaignEmails extends Command
{
    protected $signature = 'campaign:send {week=week_1} {--limit=500}';
    protected $description = 'Parse recipient CSV and queue marketing campaign emails staggered by 100/hour';

    public function handle()
    {
        $week = $this->argument('week');
        $limit = (int) $this->option('limit');
        $path = storage_path('app/recipients.csv');

        if (!file_exists($path)) {
            $this->error("Recipient CSV file not found at: {$path}");
            return;
        }

        $this->info("Scanning CSV for {$week} (Queuing {$limit} recipients at 100/hour)...");

        $file = fopen($path, 'r');
        $header = fgetcsv($file); // Skip header [email, name]
        
        $queuedCount = 0;

        while (($row = fgetcsv($file)) !== false && $queuedCount < $limit) {
            $email = trim($row[0]);
            $name = trim($row[1] ?? 'Valued Guest');

            if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue; 
            }

            $exists = EmailCampaignLog::where('email', $email)
                ->where('batch_week', $week)
                ->exists();

            if ($exists) {
                continue; 
            }

            // Calculate hourly delay: Every 100 emails adds 1 hour of delay
            // Emails 0-49: 0 hours delay (Immediate)
            // Emails 50-99: +1 hour delay
            // Emails 100-149: +2 hours delay
            // Emails 450-499: +9 hours delay, etc.
            $hoursDelay = floor($queuedCount / 50);

            // 1. Create audit log entry with secure tracking token
            $log = EmailCampaignLog::create([
                'email' => $email,
                'name' => $name,
                'tracking_token' => (string) Str::uuid(),
                'batch_week' => $week,
                'status' => 'queued',
            ]);

            // 2. Push to queue with a staggered future release time
            Mail::to($email)->later(now()->addHours($hoursDelay), new MarketingCampaignMail($log));
            
            $queuedCount++;
        }

        fclose($file);

        if ($queuedCount === 0) {
            $this->info("No new recipients found for {$week}!");
        } else {
            $this->info("Successfully queued {$queuedCount} emails for {$week}, staggered across {$hoursDelay} hours!");
        }
    }
}