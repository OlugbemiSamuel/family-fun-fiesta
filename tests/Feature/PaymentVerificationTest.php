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

class PaymentVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_records_a_pending_reference_before_initializing_paystack(): void
    {
        config()->set('paystack.sec', 'test-secret');

        $category = Category::create([
            'name' => 'Standard',
            'amount' => 15000,
            'admits' => 1,
            'event' => 'ff',
        ]);

        Http::fake(function ($request) {
            $reference = $request['reference'];
            $payment = Payment::where('tx_ref', $reference)->first();

            $this->assertNotNull($payment);
            $this->assertSame('pending', $payment->status);
            $this->assertSame(1500000, $payment->expected_amount_minor);
            $this->assertSame('', $payment->tx_id);

            return Http::response([
                'status' => true,
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/test',
                ],
            ]);
        });

        $response = $this->post('/bookings', [
            'firstname' => 'Ada',
            'lastname' => 'Obi',
            'email' => 'ada@example.com',
            'phone' => '+2348012345678',
            'quantity' => 1,
            'category_id' => (string) $category->id,
            'tickets' => [[
                'total' => 1,
                'model' => ['id' => $category->id, 'amount' => 15000],
            ]],
            'invitees' => [],
            'amount' => 15000,
        ]);

        $this->assertContains($response->getStatusCode(), [302, 409]);
        $this->assertDatabaseHas('payments', [
            'booker_id' => Booker::where('email', 'ada@example.com')->value('id'),
            'status' => 'pending',
            'expected_amount_minor' => 1500000,
        ]);
    }

    public function test_checkout_rejects_a_client_supplied_total_that_differs_from_the_database_price(): void
    {
        $category = Category::create([
            'name' => 'Standard',
            'amount' => 15000,
            'admits' => 1,
            'event' => 'ff',
        ]);
        Http::fake();

        $this->from('/tickets')
            ->post('/bookings', [
                'firstname' => 'Ada',
                'lastname' => 'Obi',
                'email' => 'ada@example.com',
                'phone' => '+2348012345678',
                'quantity' => 1,
                'category_id' => (string) $category->id,
                'tickets' => [[
                    'total' => 1,
                    'model' => ['id' => $category->id, 'amount' => 15000],
                ]],
                'invitees' => [],
                'amount' => 10,
            ])
            ->assertRedirect('/tickets')
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseCount('bookers', 0);
        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }

    public function test_a_first_successful_verification_creates_a_paid_payment_and_booking(): void
    {
        config()->set('paystack.sec', 'test-secret');
        Mail::fake();

        $category = Category::create([
            'name' => 'Standard',
            'amount' => 15239.95,
            'admits' => 1,
            'event' => 'ff',
        ]);

        $booker = Booker::create([
            'name' => 'Test Buyer',
            'email' => 'verification-test@example.com',
            'phone' => '+2348012345678',
            'is_buyer' => true,
        ]);

        Ticket::create([
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'total' => 1,
        ]);

        Http::fake([
            'api.paystack.co/transaction/verify/FF2026_firstattempt' => Http::response([
                'status' => true,
                'data' => [
                    'id' => 987654321,
                    'reference' => 'FF2026_firstattempt',
                    'status' => 'success',
                    'amount' => 1524000,
                    'currency' => 'NGN',
                    'channel' => 'card',
                    'paid_at' => '2026-10-27T06:03:00.000Z',
                    'metadata' => ['booker_id' => $booker->id],
                ],
            ]),
        ]);

        $this->getJson('/api/payments/verify/FF2026_firstattempt')
            ->assertOk()
            ->assertJsonPath('status', true);

        $payment = Payment::where('tx_ref', 'FF2026_firstattempt')->firstOrFail();

        $this->assertDatabaseHas('payments', [
            'tx_ref' => 'FF2026_firstattempt',
            'tx_id' => '987654321',
            'booker_id' => $booker->id,
            'amount' => 15240,
            'amount_minor' => 1524000,
            'status' => 'paid',
        ]);
        $this->assertDatabaseHas('bookings', [
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'payment_id' => $payment->id,
            'quantity' => 1,
            'confirmed' => true,
        ]);
        $this->assertDatabaseHas('bookers', [
            'id' => $booker->id,
            'confirmed' => true,
        ]);
        $this->assertSame(1, $payment->fresh()->send_count);
    }

    public function test_a_verified_payment_retry_succeeds_without_creating_duplicate_bookings(): void
    {
        config()->set('paystack.sec', 'test-secret');

        $category = Category::create([
            'name' => 'Standard',
            'amount' => 15240,
            'admits' => 1,
            'event' => 'ff',
        ]);

        $booker = Booker::create([
            'name' => 'Ada Obi',
            'email' => 'ada@example.com',
            'phone' => '+2348012345678',
            'confirmed' => true,
            'is_buyer' => true,
        ]);

        Ticket::create([
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'total' => 1,
        ]);

        $payment = new Payment([
            'tx_id' => 'old-pending-transaction-id',
            'tx_ref' => 'FF2026_testreference',
            'amount' => 1524000,
            'booker_id' => $booker->id,
        ]);
        $payment->status = 'pending';
        $payment->save();

        Booking::create([
            'code' => 'FF26-TEST01',
            'confirmed' => true,
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'quantity' => 1,
            'status' => 'valid',
        ]);

        Http::fake([
            'api.paystack.co/transaction/verify/FF2026_testreference' => Http::response([
                'status' => true,
                'data' => [
                    'id' => 123456789,
                    'reference' => 'FF2026_testreference',
                    'status' => 'success',
                    'amount' => 1524000,
                    'currency' => 'NGN',
                    'channel' => 'card',
                    'paid_at' => '2026-10-27T06:03:00.000Z',
                    'metadata' => ['booker_id' => $booker->id],
                ],
            ]),
        ]);

        $this->getJson('/api/payments/verify/FF2026_testreference')
            ->assertOk()
            ->assertJsonPath('status', true);

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'paid',
            'amount' => 15240,
            'amount_minor' => 1524000,
            'currency' => 'NGN',
        ]);
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseHas('bookings', [
            'booker_id' => $booker->id,
            'payment_id' => $payment->id,
            'code' => 'FF26-TEST01',
        ]);
    }

    public function test_verification_does_not_issue_tickets_when_paystack_amount_differs_from_the_pending_order(): void
    {
        config()->set('paystack.sec', 'test-secret');

        $category = Category::create([
            'name' => 'Standard',
            'amount' => 15000,
            'admits' => 1,
            'event' => 'ff',
        ]);
        $booker = Booker::create([
            'name' => 'Test Buyer',
            'email' => 'amount-check@example.com',
            'phone' => '+2348012345678',
        ]);
        Ticket::create([
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'total' => 1,
        ]);

        $payment = new Payment([
            'amount' => 15000,
            'booker_id' => $booker->id,
            'tx_ref' => 'FF2026_amountmismatch',
        ]);
        $payment->status = 'pending';
        $payment->currency = 'NGN';
        $payment->expected_amount_minor = 1500000;
        $payment->save();

        Http::fake([
            'api.paystack.co/transaction/verify/FF2026_amountmismatch' => Http::response([
                'status' => true,
                'data' => [
                    'id' => 123456789,
                    'reference' => 'FF2026_amountmismatch',
                    'status' => 'success',
                    'amount' => 1490000,
                    'currency' => 'NGN',
                    'metadata' => ['booker_id' => $booker->id],
                ],
            ]),
        ]);

        $this->getJson('/api/payments/verify/FF2026_amountmismatch')
            ->assertUnprocessable()
            ->assertJsonPath('status', false);

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertDatabaseCount('bookings', 0);
    }
}
