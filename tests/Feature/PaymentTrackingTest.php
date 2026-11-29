<?php

namespace Tests\Feature;

use App\Models\Booker;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-partner-token';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.partner.api_key', self::TOKEN);
        config()->set('services.partner.allowed_ips', null);
        config()->set('services.partner.include_phone', true);
    }

    private function paidBooking(): Payment
    {
        $category = Category::create([
            'name' => 'Group of 3',
            'amount' => 40000,
            'admits' => 3,
            'event' => 'ff',
        ]);

        $booker = Booker::create([
            'name' => 'Ada Obi',
            'email' => 'ada@example.com',
            'phone' => '+2348012345678',
            'confirmed' => true,
            'is_buyer' => true,
        ]);

        $payment = new Payment([
            'amount' => 15000,
            'booker_id' => $booker->id,
            'tx_ref' => 'FF2026_testreference',
            'tx_id' => '123456789',
        ]);
        $payment->status = 'paid';
        $payment->currency = 'NGN';
        $payment->amount_minor = 1500000;
        $payment->expected_amount_minor = 1500000;
        $payment->paid_at = now();
        $payment->save();

        Booking::create([
            'code' => 'FF26-ZMPZY9',
            'confirmed' => true,
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'payment_id' => $payment->id,
            'quantity' => 3,
            'status' => 'valid',
        ]);

        return $payment;
    }

    public function test_it_rejects_requests_without_a_valid_token(): void
    {
        $this->getJson('/api/v1/payments/track?reference=FF2026_testreference')
            ->assertStatus(401)
            ->assertJson(['success' => false]);

        $this->withHeader('Authorization', 'Bearer wrong-token')
            ->getJson('/api/v1/payments/track?reference=FF2026_testreference')
            ->assertStatus(401);
    }

    public function test_it_accepts_the_x_api_key_header(): void
    {
        $this->paidBooking();

        $this->withHeader('X-API-Key', self::TOKEN)
            ->getJson('/api/v1/payments/track?reference=FF2026_testreference')
            ->assertOk()
            ->assertJsonPath('data.status', 'success');
    }

    public function test_it_requires_a_reference(): void
    {
        $this->withHeader('Authorization', 'Bearer '.self::TOKEN)
            ->getJson('/api/v1/payments/track')
            ->assertStatus(422)
            ->assertJsonValidationErrors('reference');
    }

    public function test_it_returns_not_found_for_an_unknown_reference(): void
    {
        $this->withHeader('Authorization', 'Bearer '.self::TOKEN)
            ->getJson('/api/v1/payments/track?reference=DOES-NOT-EXIST')
            ->assertStatus(404)
            ->assertJson(['success' => false]);
    }

    public function test_it_returns_a_normalized_payment(): void
    {
        $this->paidBooking();

        $response = $this->withHeader('Authorization', 'Bearer '.self::TOKEN)
            ->getJson('/api/v1/payments/track?reference=FF2026_testreference')
            ->assertOk();

        $response->assertJson([
            'success' => true,
            'data' => [
                'status' => 'success',
                'raw_status' => 'paid',
                'reference' => 'FF2026_testreference',
                'amount' => 15000,
                'amount_minor' => 1500000,
                'currency' => 'NGN',
                'customer' => [
                    'name' => 'Ada Obi',
                    'email' => 'ada@example.com',
                    'phone' => '+2348012345678',
                ],
                'bookings' => [
                    [
                        'code' => 'FF26-ZMPZY9',
                        'category' => 'Group of 3',
                        'quantity' => 3,
                        'status' => 'valid',
                    ],
                ],
            ],
        ]);

        $response->assertJsonMissingPath('data.tx_id');
        $response->assertJsonMissingPath('data.metadata');
    }
}
