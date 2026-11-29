<?php

namespace App\Http\Controllers;

use App\Models\EmailCampaignLog;
use Illuminate\Http\Response;

class EmailTrackingController extends Controller
{
    public function trackOpen(string $token): Response
    {
        $log = EmailCampaignLog::where('tracking_token', $token)->first();

        // Record the first open timestamp only
        if ($log && is_null($log->opened_at)) {
            $log->update([
                'status' => 'opened',
                'opened_at' => now(),
            ]);
        }

        // Tiny 1x1 transparent GIF payload
        $pixel = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');

        return response($pixel, 200)
            ->header('Content-Type', 'image/gif')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }
}