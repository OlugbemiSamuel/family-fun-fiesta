<?php

namespace Tests\Feature;

use App\Models\Booker;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Payment;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PerTicketBookingTest extends TestCase
{
    use RefreshDatabase;

    private function makeCategory(string $name, int $admits): Category
    {
        return Category::create([
            'name' => $name,
            'amount' => 15000,
            'admits' => $admits,
            'event' => 'ff',
            'is_active' => true,
        ]);
    }

    public function test_verify_creates_one_booking_row_per_ticket_unit(): void
    {
        config()->set('paystack.sec', 'test-secret');
        Mail::fake();

        $category = $this->makeCategory('Group of 3', 3);
        $booker = Booker::create([
            'name' => 'Test Buyer',
            'email' => 'per-ticket@example.com',
            'phone' => '+2348012345678',
            'is_buyer' => true,
        ]);

        Ticket::create([
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'total' => 2,
        ]);

        $payment = Payment::create([
            'amount' => 30000,
            'booker_id' => $booker->id,
            'tx_ref' => 'FF2026_per_ticket',
            'expected_amount_minor' => 3000000,
            'status' => 'pending',
            'currency' => 'NGN',
        ]);

        Http::fake([
            'api.paystack.co/transaction/verify/FF2026_per_ticket' => Http::response([
                'status' => true,
                'data' => [
                    'id' => 111,
                    'reference' => 'FF2026_per_ticket',
                    'status' => 'success',
                    'amount' => 3000000,
                    'currency' => 'NGN',
                    'channel' => 'card',
                    'paid_at' => '2026-10-27T06:03:00.000Z',
                    'metadata' => ['booker_id' => $booker->id],
                ],
            ]),
        ]);

        $this->getJson('/api/payments/verify/FF2026_per_ticket')
            ->assertOk();

        // 2 tickets × 4 QRs each (Group of 3 = 4 admits per ticket) = 8 booking rows
        $this->assertDatabaseCount('bookings', 2);
        $this->assertDatabaseHas('bookings', [
            'payment_id' => $payment->id,
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'order_id' => str_pad((string) $payment->id, 4, '0', STR_PAD_LEFT),
            'ticket_number' => 1,
            'group_label' => 'Group 1',
            'quantity' => 4,
            'code' => str_pad((string) $payment->id, 4, '0', STR_PAD_LEFT).'-01',
        ]);
        $this->assertDatabaseHas('bookings', [
            'payment_id' => $payment->id,
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'order_id' => str_pad((string) $payment->id, 4, '0', STR_PAD_LEFT),
            'ticket_number' => 2,
            'group_label' => 'Group 2',
            'quantity' => 4,
            'code' => str_pad((string) $payment->id, 4, '0', STR_PAD_LEFT).'-02',
        ]);
    }

    public function test_gate_page_shows_per_ticket_label_and_attendee_details(): void
    {
        $category = $this->makeCategory('Group of 3', 3);
        $booker = Booker::create([
            'name' => 'Booker Name',
            'email' => 'booker@example.com',
            'phone' => '+2348012345678',
            'is_buyer' => true,
        ]);

        $payment = Payment::create([
            'amount' => 15000,
            'booker_id' => $booker->id,
            'tx_ref' => 'FF2026_gate',
            'status' => 'paid',
        ]);

        Booking::create([
            'order_id' => '0007',
            'ticket_number' => 2,
            'group_label' => 'Group 2',
            'code' => '0007-02',
            'confirmed' => true,
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'payment_id' => $payment->id,
            'quantity' => 4,
            'status' => 'valid',
            'attendee_name' => 'Jane Attendee',
            'attendee_email' => 'jane@example.com',
        ]);

        $this->get('/t/0007-02')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('TicketVerify')
                ->where('booking.code', '0007-02')
                ->where('booking.ticket_number', 2)
                ->where('booking.group_label', 'Group 2')
                ->where('booking.attendee_name', 'Jane Attendee')
                ->where('booking.attendee_email', 'jane@example.com')
            );
    }

    public function test_accreditation_is_admin_only(): void
    {
        $user = \App\Models\User::factory()->create([
            'email' => 'staff@example.com',
            'email_verified_at' => now(),
        ]);

        config()->set('services.admin.email', 'admin@example.com');

        $this->actingAs($user)
            ->get('/accreditation')
            ->assertForbidden();
    }

    public function test_accreditation_returns_all_tickets_for_booker(): void
    {
        config()->set('services.admin.email', 'admin@example.com');
        $admin = \App\Models\User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
        ]);

        $category = $this->makeCategory('Standard', 1);
        $booker = Booker::create([
            'name' => 'Multi Order Booker',
            'email' => 'multi@example.com',
            'phone' => '+2348012345678',
            'is_buyer' => true,
        ]);

        // Two separate orders for the same booker
        Booking::create([
            'order_id' => '0010',
            'ticket_number' => 1,
            'group_label' => 'Standard',
            'code' => '0010-01',
            'confirmed' => true,
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'quantity' => 1,
            'status' => 'valid',
        ]);
        Booking::create([
            'order_id' => '0011',
            'ticket_number' => 1,
            'group_label' => 'Standard',
            'code' => '0011-01',
            'confirmed' => true,
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'quantity' => 1,
            'status' => 'valid',
        ]);

        $this->actingAs($admin)
            ->get('/accreditation?search=multi@example.com')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Accreditation')
                ->where('bookings.data.0.code', '0010-01')
                ->where('bookings.data.1.code', '0011-01')
            );
    }

    public function test_checkin_marks_ticket_as_checked_in(): void
    {
        config()->set('services.admin.email', 'admin@example.com');
        $admin = \App\Models\User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
        ]);

        $category = $this->makeCategory('Standard', 1);
        $booker = Booker::create([
            'name' => 'Test Buyer',
            'email' => 'checkin@example.com',
            'phone' => '+2348012345678',
            'is_buyer' => true,
        ]);

        $booking = Booking::create([
            'code' => '0012-01',
            'confirmed' => true,
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'quantity' => 1,
            'status' => 'valid',
        ]);

        $this->actingAs($admin)
            ->from('/accreditation')
            ->post('/accreditation/check-in/0012-01')
            ->assertRedirect('/accreditation')
            ->assertSessionHas('status');

        $this->assertNotNull($booking->fresh()->checked_in_at);
    }
}
