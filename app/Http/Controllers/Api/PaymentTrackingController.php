<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PaymentTrackingController extends Controller
{
    /**
     * Return a normalized, read-only view of a Paystack payment.
     */
    public function show(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'reference' => ['required', 'string', 'max:120'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'The reference field is required.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $reference = trim((string) $request->query('reference'));

        $payment = Payment::with(['booker', 'bookings.category'])
            ->where('tx_ref', $reference)
            ->first();

        if (! $payment) {
            return response()->json([
                'success' => false,
                'message' => 'Payment not found.',
            ], 404);
        }

        $rawStatus = strtolower((string) $payment->status);
        $status = match ($rawStatus) {
            'paid', 'success', 'successful', 'verified' => 'success',
            'failed', 'failure', 'abandoned', 'cancelled', 'canceled' => 'failed',
            default => 'pending',
        };

        // Older verification rows stored Paystack's kobo amount in `amount`
        // before `amount_minor` existed. New rows persist both values.
        $amountMinor = $payment->amount_minor !== null
            ? (int) $payment->amount_minor
            : (int) round((float) $payment->amount);

        $customer = [
            'name' => $payment->booker?->name,
            'email' => $payment->booker?->email,
        ];

        if (config('services.partner.include_phone', true)) {
            $customer['phone'] = $payment->booker?->phone;
        }

        $bookings = $payment->bookings
            ->take(50)
            ->map(fn ($booking) => [
                'code' => $booking->code,
                'category' => $booking->category?->name,
                'quantity' => (int) ($booking->quantity ?? 1),
                'status' => $booking->status ?? ($booking->confirmed ? 'valid' : 'pending'),
                'checked_in_at' => $booking->checked_in_at?->toIso8601String(),
            ])
            ->values();

        $createdAt = $payment->created_at?->toIso8601String();
        $paidAt = $payment->paid_at?->toIso8601String();

        return response()->json([
            'success' => true,
            'data' => [
                'status' => $status,
                'raw_status' => $rawStatus,
                'reference' => $payment->tx_ref,
                'amount' => round($amountMinor / 100, 2),
                'amount_minor' => $amountMinor,
                'currency' => $payment->currency ?: 'NGN',
                'customer' => $customer,
                'bookings' => $bookings,
                'paid_at' => $paidAt,
                'timestamp' => $paidAt ?: $createdAt,
                'created_at' => $createdAt,
                'updated_at' => $payment->updated_at?->toIso8601String(),
            ],
        ]);
    }
}
