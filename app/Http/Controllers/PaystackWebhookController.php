<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaystackWebhookController extends Controller
{
    public function __invoke(Request $request, PaymentController $paymentController): JsonResponse
    {
        $secret = (string) config('paystack.sec');

        if ($secret === '') {
            return response()->json(['message' => 'Webhook verification is not configured.'], 503);
        }

        $signature = (string) $request->header('x-paystack-signature', '');
        $expectedSignature = hash_hmac('sha512', $request->getContent(), $secret);

        if ($signature === '' || ! hash_equals($expectedSignature, $signature)) {
            return response()->json(['message' => 'Invalid webhook signature.'], 401);
        }

        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload)) {
            return response()->json(['message' => 'Invalid webhook payload.'], 400);
        }

        if (($payload['event'] ?? null) !== 'charge.success') {
            return response()->json(['received' => true]);
        }

        $reference = data_get($payload, 'data.reference');

        if (! is_string($reference) || ! preg_match('/\A[A-Za-z0-9._-]{1,120}\z/', $reference)) {
            return response()->json(['message' => 'Invalid payment reference.'], 400);
        }

        $payment = Payment::query()->where('tx_ref', $reference)->first();

        if (! $payment) {
            Log::warning('A signed Paystack success webhook has no local payment attempt.');

            return response()->json(['received' => true], 202);
        }

        $verification = $paymentController->verify($reference);

        if ($verification->getStatusCode() === 200) {
            return response()->json(['received' => true]);
        }

        Log::warning('A signed Paystack success webhook could not be reconciled.', [
            'payment_id' => $payment->id,
            'verification_status' => $verification->getStatusCode(),
        ]);

        if ($verification->getStatusCode() === 402 || $verification->getStatusCode() >= 500) {
            return response()->json(['message' => 'Payment processing should be retried.'], 503);
        }

        return response()->json(['received' => true]);
    }
}
