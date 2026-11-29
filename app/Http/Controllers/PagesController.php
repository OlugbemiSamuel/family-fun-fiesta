<?php

namespace App\Http\Controllers;

use App\Exports\BookersExport;
use App\Models\Booker;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class PagesController extends Controller
{
    public function index()
    {
        return Inertia::render('Index', [
            'status' => session('status'),
        ]);
    }

    public function reserve()
    {
        return Inertia::render('Reserve', [
            'status' => session('status'),
            'event' => $this->eventDetails(),
        ]);
    }

    public function tickets()
    {

        $bookingCount = [];
        $categories = Category::where('is_active', true)
            ->where('event', 'ff')
            ->orderBy('sort_order')
            ->get();

        foreach ($categories as $key => $model) {
            $total = Booking::where('category_id', $model->id)->count();
            $quantity = Booking::where('category_id', $model->id)
                ->where('confirmed', true)
                ->get()
                ->sum(fn ($booking) => (int) ($booking->quantity ?? 1));

            $bookingCount[] = [
                'id' => $model->id,
                'total' => $total,
                'quantity' => $quantity,
            ];
        }

        return Inertia::render('Ticket', [
            'status' => session('status'),
            'categories' => $categories,
            'bookings' => $bookingCount,
            'event' => $this->eventDetails(),
        ]);
    }

    /**
     * Public ticket verification page — no login required.
     * Scanning the QR code opens this URL.
     */
    public function verifyTicket(string $code)
    {
        $booking = Booking::query()
            ->with(['booker', 'category'])
            ->where('code', $code)
            ->first();

        if (! $booking) {
            abort(404, 'Ticket not found.');
        }

        $category = $booking->category;

        // Admissions per single ticket, including the bonus adult that group
        // tiers include (Group of 3 = 4, Group of 5 = 6).
        $admitsPerTicket = $category?->admitsPerTicket() ?? 1;
        $basePerTicket = max(1, (int) ($category?->admits ?? 1));
        $bonusPerTicket = max(0, $admitsPerTicket - $basePerTicket);

        // booking.quantity is the total admissions recorded when the payment was
        // verified. The gate must show that number, not the category default,
        // because staff scanning the QR cannot see the payment page.
        $quantity = max(1, (int) ($booking->quantity ?: $admitsPerTicket));
        $ticketCount = max(1, (int) ceil($quantity / $admitsPerTicket));
        $bonusTotal = $ticketCount * $bonusPerTicket;
        $baseTotal = max(0, $quantity - $bonusTotal);

        return Inertia::render('TicketVerify', [
            'booking' => [
                'code' => $booking->code,
                'status' => $booking->status,
                'is_checked_in' => (bool) $booking->checked_in_at,
                'checked_in_at' => $booking->checked_in_at?->toIso8601String(),
                'booker' => [
                    'name' => $booking->booker?->name ?? 'Unknown',
                    'email' => $booking->booker?->email ?? 'No email on record',
                ],
                'category' => [
                    'name' => $category?->name ?? 'Unknown',
                    'admits' => $basePerTicket,
                    'bonus_adult' => $bonusPerTicket,
                    'total_admits' => $admitsPerTicket,
                ],
                'quantity' => $quantity,
                'ticket_number' => $booking->ticket_number,
                'group_label' => $booking->group_label,
                'attendee_name' => $booking->attendee_name,
                'attendee_email' => $booking->attendee_email,
                'tickets' => $ticketCount,
                'base_admits' => $baseTotal,
                'bonus_adults' => $bonusTotal,
            ],
            'flash' => session('status'),
            'event' => $this->eventDetails(),
        ]);
    }

    /**
     * Admin check-in action for a ticket code.
     */
    public function checkIn(string $code)
    {
        $booking = Booking::query()->where('code', $code)->first();

        if (! $booking) {
            return back()->withErrors(['check_in' => 'Ticket not found.']);
        }

        if ($booking->checked_in_at) {
            return redirect('/t/'.$booking->code)
                ->with('status', 'This ticket was already checked in.');
        }

        $booking->update([
            'checked_in_at' => now(),
            'checked_in_by' => auth()->id(),
        ]);

        return redirect('/t/'.$booking->code)
            ->with('status', 'Guest checked in successfully.');
    }

    /**
     * Event copy shared by the ticket and reservation pages.
     */
    private function eventDetails(): array
    {
        return [
            'title' => 'Family Fun Fiesta 2026',
            'tagline' => 'A World of Wonders',
            'date' => 'Saturday, December 26, 2026',
            'time' => '12PM – 7PM',
            'venue' => 'The Darlington Hall',
            'address' => 'Plot CDE Industrial Crescent, Off Town Planning Way, Ilupeju, Lagos.',
            'images' => ['images/2026/event-poster.jpg'],
            'logo' => 'images/2026/logo-optimized.jpg',
            'enquiries' => ['081 5421 0122', '081 0508 8877'],
            'social' => '@familyfunfiesta',
            'faqs' => [],
        ];
    }

    public function booked()
    {
        return Inertia::render('Booked', [
            'status' => session('status'),
        ]);
    }

    public function dashboard()
    {
        $stats = [];
        $categories = Category::all();
        foreach ($categories as $key => $value) {
            $stats[] = [
                'name' => $value->name,
                'total' => Booking::where('category_id', $value->id)->count(),
            ];
        }

        //
        $models = Booking::with('booker', 'booker.tickets', 'category')
            ->latest()->paginate(10);

        return Inertia::render('Dashboard', [
            'stats' => $stats,
            'models' => $models,
            'paymentStats' => $this->paymentStats(),
        ]);
    }

    /**
     * Payment health shown on the admin dashboard.
     */
    private function paymentStats(): array
    {
        $paid = Payment::query()->where('status', 'paid');

        $revenueMinor = (int) Payment::query()
            ->where('status', 'paid')
            ->sum(DB::raw('COALESCE(amount_minor, ROUND(amount * 100))'));

        return [
            'successful' => (clone $paid)->count(),
            'revenue_minor' => $revenueMinor,
            'pending' => Payment::query()
                ->where('status', 'pending')
                ->where('created_at', '>=', now()->subDays(2))
                ->count(),
            'awaiting_email' => (clone $paid)->whereNull('notified_at')->count(),
        ];
    }

    public function bookers()
    {
        $models = Booker::latest()->paginate(10);

        return Inertia::render('Bookers', [
            'status' => session('status'),
            'paymentError' => session('paymentError'),
            'models' => $models,
        ]);
    }

    public function exportQR()
    {
        return Excel::download(new BookersExport, 'attendees.xlsx');
    }
}
