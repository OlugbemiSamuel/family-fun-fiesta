<?php

namespace Tests\Feature;

use App\Mail\QrTicket;
use App\Models\Booker;
use App\Models\Category;
use App\Models\Payment;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PaystackWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_rejects_a_webhook_with_an_invalid_signature(): void
    {
        config()->set('paystack.sec', 'test-secret');

        $this->postSignedWebhook([
            'event' => 'charge.success',
            'data' => ['reference' => 'FF2026_webhooktest'],
        ], 'invalid-signature')->assertUnauthorized();

        Http::assertNothingSent();
    }

    public function test_duplicate_success_webhooks_issue_one_booking_and_send_one_ticket_email(): void
    {
        config()->set('paystack.sec', 'test-secret');
        Mail::fake();

        $category = Category::create([
            'name' => 'Standard',
            'amount' => 15000,
            'admits' => 1,
            'event' => 'ff',
        ]);
        $booker = Booker::create([
            'name' => 'Webhook Buyer',
            'email' => 'webhook@example.com',
            'phone' => '+2348012345678',
            'is_buyer' => true,
        ]);
        Ticket::create([
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'total' => 1,
        ]);

        $payment = new Payment([
            'amount' => 15000,
            'booker_id' => $booker->id,
            'tx_ref' => 'FF2026_webhooktest',
        ]);
        $payment->status = 'pending';
        $payment->currency = 'NGN';
        $payment->expected_amount_minor = 1500000;
        $payment->save();

        Http::fake([
            'api.paystack.co/transaction/verify/FF2026_webhooktest' => Http::response([
                'status' => true,
                'data' => [
                    'id' => 123456789,
                    'reference' => 'FF2026_webhooktest',
                    'status' => 'success',
                    'amount' => 1500000,
                    'currency' => 'NGN',
                    'channel' => 'card',
                    'paid_at' => '2026-11-28T00:00:00.000Z',
                    'metadata' => ['booker_id' => $booker->id],
                ],
            ]),
        ]);

        $payload = [
            'event' => 'charge.success',
            'data' => ['reference' => $payment->tx_ref],
        ];

        $this->postSignedWebhook($payload)->assertOk();
        $this->postSignedWebhook($payload)->assertOk();

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('bookings', 1);
        $this->assertSame(1, $payment->fresh()->send_count);
        Mail::assertSent(QrTicket::class, 1);
        Http::assertSentCount(2);
    }

    private function postSignedWebhook(array $payload, ?string $signature = null)
    {
        $body = json_encode($payload);
        $signature ??= hash_hmac('sha512', $body, 'test-secret');

        return $this->call('POST', '/api/paystack/webhook', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
            'CONTENT_TYPE' => 'application/json',
        ], $body);
    }
}
