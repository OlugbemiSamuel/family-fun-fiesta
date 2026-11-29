<?php

namespace Tests\Feature;

use App\Models\Booker;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardPaymentStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_reports_successful_payment_health(): void
    {
        config()->set('services.admin.email', 'admin@example.com');

        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
        ]);

        $booker = Booker::create([
            'name' => 'Test Buyer',
            'email' => 'stats@example.com',
            'phone' => '+2348012345678',
        ]);

        $paid = new Payment(['amount' => 15000, 'booker_id' => $booker->id, 'tx_ref' => 'FF2026_statspaid']);
        $paid->status = 'paid';
        $paid->amount_minor = 1500000;
        $paid->notified_at = now();
        $paid->save();

        // Legacy row without amount_minor: revenue must fall back to amount.
        $legacy = new Payment(['amount' => 10000, 'booker_id' => $booker->id, 'tx_ref' => 'FF2026_statslegacy']);
        $legacy->status = 'paid';
        $legacy->amount_minor = null;
        $legacy->notified_at = null;
        $legacy->save();

        $pending = new Payment(['amount' => 5000, 'booker_id' => $booker->id, 'tx_ref' => 'FF2026_statspending']);
        $pending->status = 'pending';
        $pending->save();

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('paymentStats.successful', 2)
                ->where('paymentStats.revenue_minor', 2500000)
                ->where('paymentStats.pending', 1)
                ->where('paymentStats.awaiting_email', 1)
            );
    }
}
