<?php

namespace App\Http\Controllers;

use App\Models\Booker;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Invitee;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use App\Services\QrTicketMailer;
use Auth;
use DB;
use Http;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Str;

class PaymentController extends Controller
{
    /**
     * Display a listing of payments (API Endpoint for partner team).
     */
    public function index(Request $request)
    {
        $query = Payment::query();

        // Exact match search by reference if provided
        if ($request->has('reference')) {
            $query->where('tx_ref', $request->query('reference'));
        }

        // Paginate results (default 15 per page)
        $payments = $query->latest()->paginate($request->query('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => $payments->items(),
            'pagination' => [
                'total' => $payments->total(),
                'current_page' => $payments->currentPage(),
                'last_page' => $payments->lastPage(),
                'per_page' => $payments->perPage(),
            ],
        ]);
    }

    /**
     * Track a single payment by reference (API Endpoint for partner team).
     */
    public function track(Request $request)
    {
        $request->validate([
            'reference' => 'required|string',
        ]);

        $reference = $request->query('reference');
        $payment = Payment::with('booker')->where('tx_ref', $reference)->first();

        if (! $payment) {
            return response()->json([
                'success' => false,
                'message' => 'Payment not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'status' => 'success',
                'raw_status' => $payment->status ?? 'paid',
                'reference' => $payment->tx_ref,
                'amount' => $payment->amount,
                'currency' => $payment->currency ?? 'NGN',
                'customer' => [
                    'name' => $payment->booker->name ?? null,
                    'email' => $payment->booker->email ?? null,
                    'phone' => $payment->booker->phone ?? null,
                ],
                'created_at' => $payment->created_at,
                'updated_at' => $payment->updated_at,
            ],
        ]);
    }

    private function createPayment($amount, $email, $meta)
    {
        try {
            $randomUUID = Str::uuid();
            $baseUrl = config('app.url');
            $reference = 'FF2026_'.Str::random(10).time();
            $payment = new Payment([
                'amount' => $amount,
                'booker_id' => $meta['booker_id'],
                'tx_ref' => $reference,
                'tx_id' => '',
            ]);
            $payment->status = 'pending';
            $payment->currency = 'NGN';
            $payment->expected_amount_minor = (int) round($amount * 100);
            $payment->metadata = json_encode($meta);
            $payment->save();

            $url = 'https://api.paystack.co/transaction/initialize';

            $response = Http::withToken(config('paystack.sec'))->post($url, [
                'reference' => $reference,
                'amount' => $amount * 100,
                'currency' => 'NGN',
                'email' => $email,
                'metadata' => $meta,
                'callback_url' => $baseUrl.'/bookings/verification/'.$randomUUID,
            ]);

            if ($response->successful()) {
                return $response->object()->data;
            }
        } catch (\Exception $e) {
            info($e->getMessage());
        }

        //
        return null;
    }

    /**
     * Store user and Init payment.
     *
     * Creates a pending payment and a Ticket order record. Per-ticket Booking
     * rows and QR/PDF emails are created later in verify() once Paystack
     * confirms the payment.
     */
    public function init(Request $request)
    {
        $input = $request->all();
        $collectAttendeeDetails = filter_var(
            $request->input('collect_attendee_details', false),
            FILTER_VALIDATE_BOOLEAN
        );
        $attendees = $request->input('attendees', []);

        $request->validate([
            'tickets' => 'required|array|size:1',
            'tickets.0.total' => 'required|integer|min:1',
            'tickets.0.model.id' => 'required|integer|exists:categories,id',
            'invitees' => 'array',
            'firstname' => 'required|string',
            'lastname' => 'required|string',
            'email' => 'required|email',
            'phone' => 'required|string',
            'amount' => 'required|integer|min:10',
            'quantity' => 'required|integer|min:1',
            'collect_attendee_details' => 'sometimes|boolean',
            'attendees' => 'sometimes|array',
            'attendees.*.name' => 'sometimes|string|max:255',
            'attendees.*.email' => 'sometimes|email|max:255',
        ]);

        $ticketQuantity = (int) $request->input('tickets.0.total');
        $category = Category::query()
            ->where('is_active', true)
            ->where('event', 'ff')
            ->find((int) $request->input('tickets.0.model.id'));

        if (! $category) {
            throw ValidationException::withMessages([
                'tickets' => 'The selected ticket category is not available.',
            ]);
        }

        if ($ticketQuantity !== (int) $request->input('quantity')) {
            throw ValidationException::withMessages([
                'quantity' => 'Ticket quantity does not match the selected order.',
            ]);
        }

        // Every unique QR needs its own name + email. A Standard ticket admits 1,
        // a Group of 3 admits 4 and a Group of 5 admits 6, so the attendee list
        // must match that total for the whole order.
        $admissionsPerTicket = $category->admitsPerTicket();
        $admissionCount = $admissionsPerTicket * $ticketQuantity;

        // When attendee details are collected, every QR must have a name +
        // email and the count must equal the admissions in the order.
        if ($collectAttendeeDetails) {
            $request->validate([
                'attendees' => 'required|array|min:1',
            ]);

            foreach ($attendees as $index => $attendee) {
                $request->validate([
                    "attendees.{$index}.name" => 'required|string|max:255',
                    "attendees.{$index}.email" => 'required|email|max:255',
                ]);
            }

            if (count($attendees) !== $admissionCount) {
                throw ValidationException::withMessages([
                    'attendees' => "Please provide a name and email for all {$admissionCount} tickets in your order.",
                ]);
            }
        }

        $amount = (int) round((float) $category->amount * $ticketQuantity);

        if ($amount < 10 || $amount !== (int) $request->input('amount')) {
            throw ValidationException::withMessages([
                'amount' => 'Order total does not match the selected ticket price.',
            ]);
        }

        $user = Auth::user();

        // Create Booker Model
        $name = $input['firstname'].' '.$input['lastname'];
        $booker = Booker::create([
            'name' => $name,
            'is_buyer' => true,
            'email' => $input['email'],
            'phone' => $input['phone'],
        ]);

        $customer = [
            'name' => $name,
            'email' => $input['email'],
            'phone_number' => $input['phone'],
        ];

        $meta = [
            'booker_id' => $booker->id,
            'quantity' => $ticketQuantity,
            'admissions_per_ticket' => $admissionsPerTicket,
            'admission_count' => $admissionCount,
            'collect_attendee_details' => $collectAttendeeDetails,
            'attendees' => $attendees,
            'category_id' => (int) $category->id,
            'category_name' => $category->name,
            'category_amount' => (float) $category->amount,
        ];

        // Store Invitees (existing flow)
        $invitees = $request->invitees;
        foreach ($invitees as $key => $value) {
            $model = Booker::create([
                'email' => $value['email'],
                'name' => $value['name'],
            ]);

            Invitee::create([
                'booker_id' => $model->id,
                'inviter_id' => $booker->id,
            ]);
        }

        // Store Tickets (order-level record, used for amount validation in verify)
        Ticket::create([
            'total' => $ticketQuantity,
            'booker_id' => $booker->id,
            'category_id' => $category->id,
        ]);

        $response = $this->createPayment($amount, $input['email'], $meta);
        if ($response) {
            return Inertia::location($response->authorization_url);
        } else {
            return redirect()->back()->withErrors(['message' => 'Operation not successful. Please try again.']);
        }
    }

    /**
     * Verify Payment.
     *
     * Creates one Booking row per ticket unit (each with its own QR), generates
     * per-ticket PDFs, and routes emails based on the attendee-details toggle.
     */
    public function verify($ref)
    {
        try {
            $url = "https://api.paystack.co/transaction/verify/$ref";
            $response = Http::withToken(config('paystack.sec'))->get($url);

            if (! $response->successful()) {
                return $this->errResponse('Unable to verify payment with Paystack', 502);
            }

            $data = $response->object()->data ?? null;

            if (! $data || ($data->status ?? null) !== 'success') {
                return $this->errResponse('Payment has not been confirmed by Paystack', 402);
            }

            if (! hash_equals((string) $ref, (string) ($data->reference ?? ''))) {
                return $this->errResponse('Paystack returned a different payment reference', 422);
            }

            $bookerId = data_get($data, 'metadata.booker_id');
            $booker = $bookerId ? Booker::find($bookerId) : null;

            if (! $booker) {
                return $this->errResponse('Payment is missing valid booking details', 422);
            }

            $tickets = Ticket::with('category')->where('booker_id', $booker->id)->get();

            if ($tickets->isEmpty() || $tickets->contains(fn ($ticket) => ! $ticket->category)) {
                return $this->errResponse('No valid tickets were found for this payment', 422);
            }

            $amountMinor = (int) ($data->amount ?? 0);

            if ($amountMinor < 1) {
                return $this->errResponse('Paystack returned an invalid payment amount', 422);
            }

            $pendingPayment = Payment::where('tx_ref', $ref)->first();

            if ($pendingPayment?->booker_id && (int) $pendingPayment->booker_id !== (int) $booker->id) {
                return $this->errResponse('Payment reference does not match the recorded ticket buyer', 422);
            }

            $expectedAmountMinor = $pendingPayment?->expected_amount_minor ?? $pendingPayment?->amount_minor;
            if ($expectedAmountMinor === null) {
                $expectedAmountMajor = (float) $tickets->sum(
                    fn ($ticket) => (float) $ticket->category->amount * max(1, (int) $ticket->total)
                );
                $expectedAmountMinor = (int) round($expectedAmountMajor) * 100;
            }

            if ($amountMinor < (int) $expectedAmountMinor) {
                return $this->errResponse('Paystack returned an amount below the recorded ticket order total', 422);
            }

            $expectedCurrency = strtoupper((string) ($pendingPayment?->currency ?: 'NGN'));
            if (! hash_equals($expectedCurrency, strtoupper((string) ($data->currency ?? '')))) {
                return $this->errResponse('Paystack returned a currency that does not match the recorded order', 422);
            }

            $metadata = $pendingPayment?->metadata ? json_decode((string) $pendingPayment->metadata, true) : [];
            $collectAttendeeDetails = filter_var($metadata['collect_attendee_details'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $attendees = is_array($metadata['attendees'] ?? null) ? $metadata['attendees'] : [];

            DB::transaction(function () use ($data, $booker, $tickets, $amountMinor, $expectedAmountMinor, $metadata, $collectAttendeeDetails, $attendees) {
                $payment = Payment::where('tx_ref', $data->reference)
                    ->lockForUpdate()
                    ->first();

                $payment ??= new Payment;
                $payment->tx_id = (string) $data->id;
                $payment->tx_ref = (string) $data->reference;
                $payment->booker_id = $booker->id;
                $payment->amount = $amountMinor / 100;
                $payment->status = 'paid';
                $payment->currency = $data->currency ?? 'NGN';
                $payment->amount_minor = $amountMinor;
                $payment->expected_amount_minor = $payment->expected_amount_minor ?? $expectedAmountMinor;
                $payment->paid_at = ! empty($data->paid_at)
                    ? \Illuminate\Support\Carbon::parse($data->paid_at)
                    : now();
                $payment->channel = $data->channel ?? null;
                $payment->metadata = json_encode($data->metadata ?? []);
                $payment->save();

                // Idempotent: if bookings already exist for this payment, skip creation.
                // Also handle legacy bookings created by init() that lack a payment_id:
                // link them to this payment instead of creating duplicates.
                $existingBooking = Booking::where('payment_id', $payment->id)->first();

                if (! $existingBooking) {
                    $existingBooking = Booking::where(function ($query) use ($booker, $tickets) {
                        $query->where('booker_id', $booker->id)
                            ->where('category_id', $tickets->first()->category_id)
                            ->whereNull('payment_id')
                            ->where('confirmed', true);
                    })->first();
                }

                if ($existingBooking) {
                    $existingBooking->update(['payment_id' => $payment->id]);
                    $this->ensureEmailsSent($payment, $booker, $tickets, $metadata);

                    return;
                }

                $this->createBookingsAndSendTickets(
                    $payment,
                    $booker,
                    $tickets,
                    $metadata,
                    $collectAttendeeDetails,
                    $attendees
                );

                $booker->confirmed = true;
                $booker->save();
            });

            return $this->okResponse('Payment verified successfully', []);
        } catch (\Throwable $e) {
            info('VERIFY ERROR: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine());

            return $this->errResponse('Payment could not be verified', 500);
        }
    }

    /**
     * Create one Booking row per admitted guest (one unique QR each) and send
     * the ticket emails.
     *
     * Codes are sequential across the whole order: 0006-01, 0006-02, ... A
     * Group of 3 ticket yields 4 codes, a Group of 5 yields 6, Standard 1.
     *
     * Toggle OFF: the buyer gets one email containing one multi-page PDF per
     * purchased ticket. Toggle ON: every attendee gets their own single-page
     * PDF with only their QR.
     */
    private function createBookingsAndSendTickets(
        Payment $payment,
        Booker $booker,
        $tickets,
        array $metadata,
        bool $collectAttendeeDetails,
        array $attendees
    ): void {
        $category = $tickets->first()->category;
        $orderCode = str_pad((string) $payment->id, 4, '0', STR_PAD_LEFT);
        $admissionsPerTicket = $category->admitsPerTicket();
        $sequence = 1;
        $groupIndex = 0;
        $groups = [];

        foreach ($tickets as $ticket) {
            $unitCount = max(1, (int) $ticket->total);

            for ($i = 0; $i < $unitCount; $i++) {
                $groupIndex++;
                $groupLabel = $category->isGroup() ? "Group {$groupIndex}" : 'Standard';
                $group = [];

                for ($admission = 1; $admission <= $admissionsPerTicket; $admission++) {
                    $suffix = str_pad((string) $sequence, 2, '0', STR_PAD_LEFT);
                    $attendee = $collectAttendeeDetails ? ($attendees[$sequence - 1] ?? null) : null;

                    $group[] = Booking::create([
                        'order_id' => $orderCode,
                        'ticket_number' => $category->isGroup() ? $admission : $groupIndex,
                        'group_label' => $groupLabel,
                        'code' => "{$orderCode}-{$suffix}",
                        'confirmed' => true,
                        'booker_id' => $booker->id,
                        'category_id' => $category->id,
                        'payment_id' => $payment->id,
                        'quantity' => 1,
                        'status' => 'valid',
                        'attendee_name' => $attendee['name'] ?? null,
                        'attendee_email' => $attendee['email'] ?? null,
                    ]);

                    $sequence++;
                }

                $groups[] = $group;
            }
        }

        $this->deliverTickets($payment, $booker, $category, $groups, $collectAttendeeDetails);
    }

    /**
     * Send the generated tickets: one email per attendee (toggle ON) or one
     * order email to the buyer with every purchased ticket's PDF (toggle OFF).
     *
     * Email failures must never roll back the booking or fail verification.
     *
     * @param  array<int, array<int, Booking>>  $groups
     */
    private function deliverTickets(
        Payment $payment,
        Booker $booker,
        Category $category,
        array $groups,
        bool $collectAttendeeDetails
    ): void {
        $mailer = app(QrTicketMailer::class);

        if ($collectAttendeeDetails) {
            foreach ($groups as $group) {
                foreach ($group as $booking) {
                    $recipient = (object) [
                        'name' => $booking->attendee_name ?? $booker->name,
                        'email' => $booking->attendee_email ?? $booker->email,
                    ];

                    try {
                        $mailer->sendForBooking($booking, $category, $recipient);
                        $this->recordPaymentEmail($payment);
                    } catch (\Throwable $e) {
                        info('Ticket QR email could not be sent for booking '.$booking->id.': '.$e->getMessage());
                    }
                }
            }

            return;
        }

        try {
            $mailer->sendOrderToBuyer($groups, $category, $booker);
            $this->recordPaymentEmail($payment);
        } catch (\Throwable $e) {
            info('Ticket order email could not be sent for payment '.$payment->id.': '.$e->getMessage());
        }
    }

    /**
     * Record one delivered ticket email on the payment record.
     */
    private function recordPaymentEmail(Payment $payment): void
    {
        Payment::whereKey($payment->id)
            ->where('status', 'paid')
            ->increment('send_count', 1);

        $payment->forceFill(['notified_at' => now()])->save();
    }

    /**
     * If bookings already exist (retry), ensure emails are sent for any ticket
     * that has not been notified yet.
     */
    private function ensureEmailsSent(Payment $payment, Booker $booker, $tickets, array $metadata): void
    {
        $collectAttendeeDetails = filter_var($metadata['collect_attendee_details'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $bookings = Booking::where('payment_id', $payment->id)
            ->orderBy('ticket_number')
            ->get();

        $pending = $bookings->reject(fn (Booking $booking) => $booking->isNotified())->values();

        if ($pending->isEmpty()) {
            return;
        }

        $category = $bookings->first()?->category;
        if (! $category) {
            return;
        }

        if ($collectAttendeeDetails) {
            $mailer = app(QrTicketMailer::class);

            foreach ($pending as $booking) {
                $recipient = (object) [
                    'name' => $booking->attendee_name ?? $booker->name,
                    'email' => $booking->attendee_email ?? $booker->email,
                ];

                try {
                    $mailer->sendForBooking($booking, $category, $recipient);
                    $this->recordPaymentEmail($payment);
                } catch (\Throwable $e) {
                    info('Ticket QR email could not be resent for booking '.$booking->id.': '.$e->getMessage());
                }
            }

            return;
        }

        // Buyer delivery: rebuild the purchased-ticket groups from the codes so
        // one multi-page PDF is produced per purchased ticket.
        $groups = $bookings
            ->groupBy(fn (Booking $booking) => $category->isGroup()
                ? $booking->order_id.'|'.$booking->group_label
                : $booking->code)
            ->map(fn ($group) => $group->sortBy('ticket_number')->values()->all())
            ->values()
            ->all();

        try {
            app(QrTicketMailer::class)->sendOrderToBuyer($groups, $category, $booker);
            $this->recordPaymentEmail($payment);
        } catch (\Throwable $e) {
            info('Ticket order email could not be resent for payment '.$payment->id.': '.$e->getMessage());
        }
    }

    public function sendQR(Request $request)
    {
        $IDs = $request->ids ?? [];
        foreach ($IDs as $id) {
            $booking = Booking::query()->with(['booker', 'category'])->find($id);
            if ($booking) {
                app(QrTicketMailer::class)->sendForBooking($booking, $booking->category, $booking->booker);
            }
        }

        return redirect()->back();
    }

    public function sendQrViaBooker($id)
    {
        $booker = Booker::find($id);
        $tickets = Ticket::where('booker_id', $booker->id)->with('category')->get();
        $category = $tickets->first()?->category;

        if (! $category) {
            return back()->with('paymentError', 'No ticket category found for this booker.');
        }

        $model = $this->createBooking([
            'confirmed' => true,
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'quantity' => $category->admitsPerTicket(),
        ]);

        app(QrTicketMailer::class)->sendForBooking($model, $category, $booker);

        $booker->confirmed = true;
        $booker->save();

        return to_route('dashboard.bookers');
    }

    // function createUser(Request $request) {

    //     $input = $request->all();
    //     $request->validate([
    //         'firstname' => 'required|string',
    //         'lastname' => 'required|string',
    //         'email' => 'required|email',
    //         'phone' => 'required|string',
    //         'category' => 'required|string',
    //         'quantity' => 'required|integer|min:1',
    //     ]);

    //     // Create Booker Model
    //     $name = $input['firstname'] . ' ' . $input['lastname'];
    //     $booker = Booker::create([
    //         'name' => $name,
    //         'is_buyer' => true,
    //         'confirmed' => true,
    //         'email' => $input['email'],
    //         'phone' => $input['phone'],
    //     ]);

    //     //
    //     $code = $this->genCode();
    //     $category = Category::firstOrCreate(['name' => $input['category']]);

    //     $payload = [
    //         'code' => 'TMP-'.Str::uuid(),
    //         'confirmed' => true,
    //         'booker_id' => $booker->id,
    //         'category_id' => $category->id,
    //         'quantity' => $input['quantity'],
    //     ];

    //     //
    //     $model = Booking::create($payload);
    //     $this->sendTickets($model, false);

    //     //
    //     return redirect()->back();
    // }

    /**
     * @deprecated Use per-ticket sendTicketEmail instead. Kept for legacy callers.
     */
    private function createBooking(array $attributes): Booking
    {
        $booking = Booking::create($attributes + [
            'code' => 'TMP-'.Str::uuid(),
        ]);

        $booking->code = str_pad((string) $booking->id, 4, '0', STR_PAD_LEFT);
        $booking->save();

        return $booking;
    }
}
