<?php

namespace App\Http\Controllers;

use App\Models\Booker;
use App\Models\Booking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccreditationController extends Controller
{
    /**
     * Accreditation dashboard — admin/staff only.
     * Search by booker name or email, view all tickets across all orders,
     * and check in individual tickets.
     */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $search = $filters['search'] ?? '';

        $query = Booking::query()
            ->with(['booker', 'category'])
            ->where('confirmed', true)
            ->orderBy('checked_in_at', 'asc')
            ->orderBy('created_at', 'desc');

        if ($search !== '') {
            $query->whereHas('booker', function ($q) use ($search) {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        $bookings = $query->paginate(25)->withQueryString();

        // Recent check-ins (last 20)
        $recentCheckIns = Booking::query()
            ->with(['booker', 'category'])
            ->whereNotNull('checked_in_at')
            ->orderByDesc('checked_in_at')
            ->limit(20)
            ->get()
            ->map(fn ($booking) => [
                'code' => $booking->code,
                'ticket_label' => $booking->ticketLabel(),
                'booker_name' => $booking->booker?->name ?? 'Unknown',
                'attendee_name' => $booking->attendee_name ?? $booking->booker?->name ?? 'Unknown',
                'category' => $booking->category?->name ?? 'Unknown',
                'checked_in_at' => $booking->checked_in_at?->toIso8601String(),
            ]);

        return Inertia::render('Accreditation', [
            'bookings' => $bookings,
            'recentCheckIns' => $recentCheckIns,
            'filters' => ['search' => $search],
            'status' => session('status'),
            'error' => session('paymentError'),
        ]);
    }

    /**
     * Check in a single ticket via the accreditation page.
     */
    public function checkIn(string $code): RedirectResponse
    {
        $booking = Booking::query()->where('code', $code)->first();

        if (! $booking) {
            return back()->with('paymentError', 'Ticket not found.');
        }

        if ($booking->checked_in_at) {
            return back()->with('status', "Ticket {$code} was already checked in.");
        }

        $booking->update([
            'checked_in_at' => now(),
            'checked_in_by' => auth()->id(),
        ]);

        return back()->with('status', "Ticket {$code} ({$booking->ticketLabel()}) checked in successfully.");
    }
}
