<?php

namespace Tests\Feature;

use App\Mail\QrTicket;
use App\Models\Booker;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Payment;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PerTicketBookingTest extends TestCase
{
    use RefreshDatabase;

    private function pdfPageCount(string $path): int
    {
        if (! is_file($path)) {
            return 0;
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            return 0;
        }

        return preg_match('/\/Type\s*\/Pages\b.*?\/Count\s+(\d+)/s', $contents, $matches)
            ? (int) $matches[1]
            : 0;
    }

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

    public function test_verify_creates_one_unique_qr_per_admission(): void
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

        // 2 tickets × 4 admissions (Group of 3 = 3 + 1 bonus adult) = 8 unique QRs.
        $order = str_pad((string) $payment->id, 4, '0', STR_PAD_LEFT);

        $this->assertDatabaseCount('bookings', 8);

        // Group 1 owns codes 01-04, each ticket_number 1..4.
        foreach ([1, 2, 3, 4] as $position) {
            $this->assertDatabaseHas('bookings', [
                'payment_id' => $payment->id,
                'booker_id' => $booker->id,
                'category_id' => $category->id,
                'order_id' => $order,
                'code' => $order.'-'.str_pad((string) $position, 2, '0', STR_PAD_LEFT),
                'ticket_number' => $position,
                'group_label' => 'Group 1',
                'quantity' => 1,
            ]);
        }

        // Group 2 owns codes 05-08.
        foreach ([5, 6, 7, 8] as $offset => $position) {
            $this->assertDatabaseHas('bookings', [
                'payment_id' => $payment->id,
                'booker_id' => $booker->id,
                'category_id' => $category->id,
                'order_id' => $order,
                'code' => $order.'-'.str_pad((string) $position, 2, '0', STR_PAD_LEFT),
                'ticket_number' => $offset + 1,
                'group_label' => 'Group 2',
                'quantity' => 1,
            ]);
        }

        // Every code is unique.
        $this->assertSame(8, Booking::where('payment_id', $payment->id)->distinct('code')->count('code'));

        // Toggle OFF: a single buyer email carrying one PDF per purchased ticket.
        Mail::assertSent(QrTicket::class, 1);
        Mail::assertSent(QrTicket::class, function (QrTicket $mail) {
            return count($mail->attachments()) === 2;
        });
    }

    public function test_one_group_ticket_renders_one_multi_page_pdf(): void
    {
        config()->set('paystack.sec', 'test-secret');
        config()->set('mail.default', 'log');

        $category = $this->makeCategory('Group of 3', 3);
        $email = 'single-group-'.uniqid().'@example.com';
        $emailKey = str_replace(['@', '.'], ['_at_', '_dot_'], $email);
        $booker = Booker::create([
            'name' => 'Single Ticket Buyer',
            'email' => $email,
            'phone' => '+2348012345678',
            'is_buyer' => true,
        ]);
        Ticket::create([
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'total' => 1,
        ]);
        $payment = Payment::create([
            'amount' => 15000,
            'booker_id' => $booker->id,
            'tx_ref' => 'FF2026_single_group',
            'expected_amount_minor' => 1500000,
            'status' => 'pending',
            'currency' => 'NGN',
        ]);

        Http::fake([
            'api.paystack.co/transaction/verify/FF2026_single_group' => Http::response([
                'status' => true,
                'data' => [
                    'id' => 333,
                    'reference' => 'FF2026_single_group',
                    'status' => 'success',
                    'amount' => 1500000,
                    'currency' => 'NGN',
                    'channel' => 'card',
                    'paid_at' => '2026-10-27T06:03:00.000Z',
                    'metadata' => ['booker_id' => $booker->id],
                ],
            ]),
        ]);

        try {
            $this->getJson('/api/payments/verify/FF2026_single_group')->assertOk();

            $this->assertDatabaseCount('bookings', 4);
            $orderCode = str_pad((string) $payment->id, 4, '0', STR_PAD_LEFT);
            $pdfPath = storage_path('app/tickets/'.$emailKey.'/'.$orderCode.'-Group-1.pdf');
            $this->assertFileExists($pdfPath);
            $this->assertSame(4, $this->pdfPageCount($pdfPath));
        } finally {
            File::deleteDirectory(storage_path('app/tickets/'.$emailKey));
            File::deleteDirectory(public_path('qrcode/'.$emailKey));
        }
    }

    public function test_multiple_standard_tickets_render_distinct_pdfs(): void
    {
        config()->set('paystack.sec', 'test-secret');
        config()->set('mail.default', 'log');

        $category = $this->makeCategory('Standard', 1);
        $email = 'multiple-standard-'.uniqid().'@example.com';
        $emailKey = str_replace(['@', '.'], ['_at_', '_dot_'], $email);
        $booker = Booker::create([
            'name' => 'Standard Buyer',
            'email' => $email,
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
            'tx_ref' => 'FF2026_multiple_standard',
            'expected_amount_minor' => 3000000,
            'status' => 'pending',
            'currency' => 'NGN',
        ]);

        Http::fake([
            'api.paystack.co/transaction/verify/FF2026_multiple_standard' => Http::response([
                'status' => true,
                'data' => [
                    'id' => 444,
                    'reference' => 'FF2026_multiple_standard',
                    'status' => 'success',
                    'amount' => 3000000,
                    'currency' => 'NGN',
                    'channel' => 'card',
                    'paid_at' => '2026-10-27T06:03:00.000Z',
                    'metadata' => ['booker_id' => $booker->id],
                ],
            ]),
        ]);

        try {
            $this->getJson('/api/payments/verify/FF2026_multiple_standard')->assertOk();

            $this->assertDatabaseCount('bookings', 2);
            $bookings = Booking::where('payment_id', $payment->id)->orderBy('code')->get();
            $this->assertSame([1, 2], $bookings->pluck('ticket_number')->all());

            $orderCode = str_pad((string) $payment->id, 4, '0', STR_PAD_LEFT);
            foreach ($bookings as $booking) {
                $pdfPath = storage_path('app/tickets/'.$emailKey.'/'.$orderCode.'-Standard-'.$booking->code.'.pdf');
                $this->assertFileExists($pdfPath);
                $this->assertSame(1, $this->pdfPageCount($pdfPath));
            }
        } finally {
            File::deleteDirectory(storage_path('app/tickets/'.$emailKey));
            File::deleteDirectory(public_path('qrcode/'.$emailKey));
        }
    }

    public function test_attendee_toggle_requires_details_for_every_qr(): void
    {
        $category = $this->makeCategory('Group of 3', 3);

        $this->post('/bookings', [
            'firstname' => 'Ada',
            'lastname' => 'Obi',
            'email' => 'ada@example.com',
            'phone' => '+2348012345678',
            'quantity' => 1,
            'category_id' => (string) $category->id,
            'amount' => 15000,
            'coupon' => '',
            'invitees' => [],
            'tickets' => [[
                'total' => 1,
                'model' => ['id' => $category->id, 'amount' => 15000],
            ]],
            'collect_attendee_details' => true,
            // Group of 3 needs 4 guests, only one supplied.
            'attendees' => [['name' => 'One Guest', 'email' => 'one@example.com']],
        ])->assertSessionHasErrors('attendees');
    }

    public function test_attendee_toggle_renders_a_single_page_pdf_for_each_guest(): void
    {
        config()->set('paystack.sec', 'test-secret');
        config()->set('mail.default', 'log');

        $category = $this->makeCategory('Group of 3', 3);
        $email = 'attendee-split-'.uniqid().'@example.com';
        $emailKey = str_replace(['@', '.'], ['_at_', '_dot_'], $email);
        $booker = Booker::create([
            'name' => 'Group Buyer',
            'email' => $email,
            'phone' => '+2348012345678',
            'is_buyer' => true,
        ]);

        Ticket::create([
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'total' => 1,
        ]);

        $attendees = [
            ['name' => 'Guest One', 'email' => 'guest1@example.com'],
            ['name' => 'Guest Two', 'email' => 'guest2@example.com'],
            ['name' => 'Guest Three', 'email' => 'guest3@example.com'],
            ['name' => 'Guest Four', 'email' => 'guest4@example.com'],
        ];

        $payment = Payment::create([
            'amount' => 15000,
            'booker_id' => $booker->id,
            'tx_ref' => 'FF2026_attendee_split',
        ]);
        $payment->expected_amount_minor = 1500000;
        $payment->status = 'pending';
        $payment->currency = 'NGN';
        $payment->metadata = json_encode([
            'collect_attendee_details' => true,
            'attendees' => $attendees,
        ]);
        $payment->save();

        Http::fake([
            'api.paystack.co/transaction/verify/FF2026_attendee_split' => Http::response([
                'status' => true,
                'data' => [
                    'id' => 222,
                    'reference' => 'FF2026_attendee_split',
                    'status' => 'success',
                    'amount' => 1500000,
                    'currency' => 'NGN',
                    'channel' => 'card',
                    'paid_at' => '2026-10-27T06:03:00.000Z',
                    'metadata' => ['booker_id' => $booker->id],
                ],
            ]),
        ]);

        try {
            $this->getJson('/api/payments/verify/FF2026_attendee_split')
                ->assertOk();

            $this->assertDatabaseCount('bookings', 4);
            $orderCode = str_pad((string) $payment->id, 4, '0', STR_PAD_LEFT);

            foreach ($attendees as $index => $attendee) {
                $code = $orderCode.'-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
                $this->assertDatabaseHas('bookings', [
                    'payment_id' => $payment->id,
                    'code' => $code,
                    'ticket_number' => $index + 1,
                    'group_label' => 'Group 1',
                    'quantity' => 1,
                    'attendee_name' => $attendee['name'],
                    'attendee_email' => $attendee['email'],
                ]);

                $pdfPath = storage_path('app/tickets/'.$emailKey.'/'.$code.'.pdf');
                $qrPath = public_path('qrcode/'.$emailKey.'/'.$code.'.png');
                $this->assertFileExists($pdfPath);
                $this->assertSame(1, $this->pdfPageCount($pdfPath));
                $this->assertFileExists($qrPath);
            }
        } finally {
            File::deleteDirectory(storage_path('app/tickets/'.$emailKey));
            File::deleteDirectory(public_path('qrcode/'.$emailKey));
        }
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
